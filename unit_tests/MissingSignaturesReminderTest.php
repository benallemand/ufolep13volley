<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/SqlManager.php';
require_once __DIR__ . '/../classes/Emails.php';

/**
 * Issue #538 — rappels des signatures manquantes à J+3 et J+6 après le match,
 * avant la date limite de J+7 ; le rappel du lundi ne garde que les matchs
 * dont la date limite est passée.
 *
 * Division de test « 96 » du championnat masculin. Les matchs de test n'ont
 * pas de créneau : leur date limite est J+7 à 23:59.
 */
class MissingSignaturesReminderTest extends UfolepTestCase
{
    private Emails $emails;
    private array $team = array();
    private int $id_court;
    private int $max_email_id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emails = new Emails();
        $this->delete_test_data();
        // la base contient d'autres matchs incomplets, relancés dans la même passe :
        // leurs emails sont retirés au tearDown
        $this->max_email_id = (int)($this->sql->execute("SELECT MAX(id) AS id FROM emails")[0]['id'] ?? 0);
        $id_club = $this->sql->execute("INSERT INTO clubs SET nom = 'issue538 club'");
        $this->id_court = $this->sql->execute("INSERT INTO gymnase SET nom = 'issue538 court'");
        foreach (array('A', 'B') as $k) {
            $this->team[$k] = $this->sql->execute("INSERT INTO equipes SET code_competition = 'm', nom_equipe = ?, id_club = ?",
                array(array('type' => 's', 'value' => "issue538 $k"), array('type' => 'i', 'value' => $id_club)));
            $id_player = $this->sql->execute("INSERT INTO joueurs SET prenom = 'issue538', nom = ?, email = ?",
                array(array('type' => 's', 'value' => $k), array('type' => 's', 'value' => strtolower($k) . '@issue538.test')));
            $this->sql->execute("INSERT INTO joueur_equipe SET id_joueur = ?, id_equipe = ?, is_leader = 1",
                array(array('type' => 'i', 'value' => $id_player), array('type' => 'i', 'value' => $this->team[$k])));
        }
        $this->connect_as_admin();
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        $this->sql->execute("DELETE FROM emails WHERE id > ?", array(array('type' => 'i', 'value' => $this->max_email_id)));
        parent::tearDown();
    }

    private function delete_test_data(): void
    {
        // match_reminders : supprimés avec les matchs (ON DELETE CASCADE)
        $this->sql->execute("DELETE FROM matches WHERE code_match LIKE 'ISS538_%'");
        $this->sql->execute("DELETE FROM joueurs WHERE prenom = 'issue538'");
        $this->sql->execute("DELETE FROM equipes WHERE nom_equipe LIKE 'issue538 %'");
        $this->sql->execute("DELETE FROM clubs WHERE nom = 'issue538 club'");
        $this->sql->execute("DELETE FROM gymnase WHERE nom = 'issue538 court'");
        $this->sql->execute("DELETE FROM emails WHERE subject LIKE '%ISS538_%'");
    }

    /** Match joué il y a $days jours ; l'équipe A a tout signé, sauf si $complete_a vaut false. */
    private function match(int $days, bool $complete_a = true, bool $complete_b = false): string
    {
        static $n = 0;
        $n++;
        $code = sprintf('ISS538_%02d', $n);
        $date = date('Y-m-d', strtotime("-$days days"));
        $id_match = $this->sql->execute(
            "INSERT INTO matches SET code_match = ?, code_competition = 'm', division = '96',
                id_equipe_dom = ?, id_equipe_ext = ?, id_gymnasium = ?,
                date_reception = ?, date_original = ?, match_status = 'CONFIRMED',
                is_sign_team_dom = ?, is_sign_match_dom = ?, is_sign_team_ext = ?, is_sign_match_ext = ?",
            array(array('type' => 's', 'value' => $code),
                  array('type' => 'i', 'value' => $this->team['A']), array('type' => 'i', 'value' => $this->team['B']),
                  array('type' => 'i', 'value' => $this->id_court),
                  array('type' => 's', 'value' => $date), array('type' => 's', 'value' => $date),
                  array('type' => 'i', 'value' => (int)$complete_a), array('type' => 'i', 'value' => (int)$complete_a),
                  array('type' => 'i', 'value' => (int)$complete_b), array('type' => 'i', 'value' => (int)$complete_b)));
        foreach (array('A' => $complete_a, 'B' => $complete_b) as $k => $complete) {
            if ($complete) {
                $this->sql->execute("INSERT INTO survey SET id_match = ?, id_equipe = ?, user_id = 1",
                    array(array('type' => 'i', 'value' => $id_match), array('type' => 'i', 'value' => $this->team[$k])));
            }
        }
        return $code;
    }

    /** Forfait de B déclaré il y a $days jours : 25-0 sur trois sets, aucune fiche équipe. */
    private function forfeit(int $days, bool $sign_dom, bool $sign_ext): string
    {
        $code = $this->match($days, false, false);
        $this->sql->execute(
            "UPDATE matches SET set_1_dom = 25, set_2_dom = 25, set_3_dom = 25, set_1_ext = 0, set_2_ext = 0, set_3_ext = 0,
                is_sign_match_dom = ?, is_sign_match_ext = ? WHERE code_match = ?",
            array(array('type' => 'i', 'value' => (int)$sign_dom), array('type' => 'i', 'value' => (int)$sign_ext),
                  array('type' => 's', 'value' => $code)));
        return $code;
    }

    private function emails_for(string $code): array
    {
        return $this->sql->execute("SELECT * FROM emails WHERE subject LIKE ? ORDER BY id",
            array(array('type' => 's', 'value' => "%$code%")));
    }

    private function reminders_for(string $code): array
    {
        return array_map('intval', array_column($this->sql->execute(
            "SELECT r.step FROM match_reminders r JOIN matches m ON m.id_match = r.id_match WHERE m.code_match = ? ORDER BY r.step",
            array(array('type' => 's', 'value' => $code))), 'step'));
    }

    public function test_rappel_a_j3_a_la_seule_equipe_concernee(): void
    {
        $code = $this->match(3);
        $this->emails->insert_mail_missing_signatures_reminders();
        $emails = $this->emails_for($code);
        $this->assertCount(1, $emails);
        $this->assertSame('b@issue538.test', $emails[0]['to_email']);
        $this->assertStringContainsString("Match $code, rappel", $emails[0]['subject']);
        $this->assertStringNotContainsString('dernier rappel', $emails[0]['subject']);
        $this->assertSame(array(3), $this->reminders_for($code));
    }

    public function test_le_rappel_annonce_la_date_limite_sans_sanction(): void
    {
        $code = $this->match(3);
        $this->emails->insert_mail_missing_signatures_reminders();
        $body = $this->emails_for($code)[0]['body'];
        $this->assertStringContainsString('Date limite : ', $body);
        $this->assertStringContainsString('à 23:59', $body);
        $this->assertStringContainsString('le match pourra être sanctionné', $body);
        $this->assertStringContainsString('commission en fin de saison', $body);
        $this->assertStringContainsString('#feuille', $body);
        $this->assertDoesNotMatchRegularExpression('/point|pénalité/i', $body);
    }

    public function test_jamais_deux_fois_le_meme_rappel(): void
    {
        $code = $this->match(4);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertCount(1, $this->emails_for($code));
        $this->assertSame(array(3), $this->reminders_for($code));
    }

    public function test_dernier_rappel_a_j6(): void
    {
        $code = $this->match(6);
        $this->emails->insert_mail_missing_signatures_reminders();
        $emails = $this->emails_for($code);
        $this->assertCount(1, $emails);
        $this->assertStringContainsString("Match $code, dernier rappel", $emails[0]['subject']);
        // le rappel de J+3, manqué, ne part plus : seul le dernier compte
        $this->assertSame(array(6), $this->reminders_for($code));
    }

    public function test_j7_avant_la_date_limite_le_dernier_rappel_part_encore(): void
    {
        // sans créneau, la date limite est ce soir à 23:59
        $code = $this->match(7);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertSame(array(6), $this->reminders_for($code));
    }

    public function test_pas_de_rappel_trop_tot_ni_apres_la_date_limite(): void
    {
        $early = $this->match(2);
        $late = $this->match(8);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertCount(0, $this->emails_for($early));
        $this->assertCount(0, $this->emails_for($late));
        $this->assertSame(array(), $this->reminders_for($late));
    }

    public function test_pas_de_rappel_pour_un_match_complet(): void
    {
        $code = $this->match(3, true, true);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertCount(0, $this->emails_for($code));
    }

    public function test_les_deux_equipes_relancees_si_aucune_n_a_signe(): void
    {
        $code = $this->match(3, false, false);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertSame('a@issue538.test;b@issue538.test', $this->emails_for($code)[0]['to_email']);
    }

    /** Forfait : ni fiche équipe ni sondage réclamés ; seule l'équipe qui n'a pas signé la feuille est relancée. */
    public function test_forfait_seule_la_feuille_de_match_est_reclamee(): void
    {
        $code = $this->forfeit(3, true, false);
        $this->emails->insert_mail_missing_signatures_reminders();
        $emails = $this->emails_for($code);
        $this->assertCount(1, $emails);
        $this->assertSame('b@issue538.test', $emails[0]['to_email']);
        $this->assertStringContainsString('sans objet (forfait)', $emails[0]['body']);
        $this->assertStringNotContainsString('#presents', $emails[0]['body']);
    }

    public function test_forfait_feuilles_signees_pas_de_rappel(): void
    {
        // sondages non remplis : pas exigés pour un forfait
        $code = $this->forfeit(3, true, true);
        $this->emails->insert_mail_missing_signatures_reminders();
        $this->assertCount(0, $this->emails_for($code));
    }

    public function test_le_rappel_du_lundi_ne_garde_que_les_matchs_hors_delai(): void
    {
        $recent = $this->match(3);
        $late = $this->match(8);
        $this->emails->insert_mail_match_not_fully_signed();
        $this->assertCount(0, $this->emails_for($recent));
        $emails = $this->emails_for($late);
        $this->assertCount(1, $emails);
        $this->assertSame('b@issue538.test', $emails[0]['to_email']);
    }
}
