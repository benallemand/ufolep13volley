<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/SqlManager.php';
require_once __DIR__ . '/../classes/MatchMgr.php';

/**
 * Journal du match (#555) : qui a fait quoi et quand, pour la commission.
 *
 * - une modification du match décrit ce qui a changé (score set par set,
 *   date, réception inversée…) au lieu de « le match a été modifié » ;
 * - le journal reprend les actions qui citent le code du match, et seulement
 *   lui (pas un code qui le prolonge) ;
 * - il est réservé aux administrateurs.
 */
class MatchJournalTest extends UfolepTestCase
{
    private const CODE = 'MJRNL_01';
    private MatchMgr $match_manager;
    private array $teams = array();
    private int $id_match;

    protected function setUp(): void
    {
        parent::setUp();
        $this->match_manager = new MatchMgr();
        $this->delete_test_data();
        $this->sql->execute("INSERT INTO competitions SET code_competition = 'uj', libelle = 'journal tests', id_compet_maitre = 'uj'");
        foreach (array('dom', 'ext') as $side) {
            $id_club = $this->sql->execute("INSERT INTO clubs SET nom = 'mjrnl club $side'");
            $this->teams[$side] = (int)$this->sql->execute(
                "INSERT INTO equipes SET code_competition = 'uj', nom_equipe = 'mjrnl team $side', id_club = ?",
                array(array('type' => 'i', 'value' => $id_club)));
        }
        $this->id_match = (int)$this->sql->execute(
            "INSERT INTO matches SET code_match = ?, code_competition = 'uj', division = '1',
                id_equipe_dom = ?, id_equipe_ext = ?, date_reception = '2031-01-15', match_status = 'CONFIRMED'",
            array(
                array('type' => 's', 'value' => self::CODE),
                array('type' => 'i', 'value' => $this->teams['dom']),
                array('type' => 'i', 'value' => $this->teams['ext']),
            ));
    }

    private function delete_test_data(): void
    {
        $this->sql->execute("DELETE FROM activity WHERE comment LIKE '%MJRNL\\_%'");
        $this->sql->execute("DELETE FROM emails WHERE body LIKE '%MJRNL\\_%'");
        $this->sql->execute("DELETE FROM matches WHERE code_match LIKE 'MJRNL\\_%'");
        $this->sql->execute("DELETE FROM equipes WHERE nom_equipe LIKE 'mjrnl team %'");
        $this->sql->execute("DELETE FROM clubs WHERE nom LIKE 'mjrnl club %'");
        $this->sql->execute("DELETE FROM competitions WHERE code_competition = 'uj'");
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        parent::tearDown();
    }

    private function last_comment(): string
    {
        $rows = $this->sql->execute(
            "SELECT comment FROM activity WHERE comment LIKE '%MJRNL\\_01%' ORDER BY id DESC LIMIT 1");
        return (string)($rows[0]['comment'] ?? '');
    }

    public function test_le_score_se_lit_set_par_set(): void
    {
        $match = array('set_1_dom' => 25, 'set_1_ext' => 20, 'set_2_dom' => 22, 'set_2_ext' => 25,
            'set_3_dom' => 25, 'set_3_ext' => 18, 'set_4_dom' => 26, 'set_4_ext' => 24);
        self::assertSame('3-1 (25-20, 22-25, 25-18, 26-24)', MatchMgr::score_label($match));
        self::assertSame('2-3 (25-20, 20-25, 25-23, 19-25, 13-15)', MatchMgr::score_label(array(
            'set_1_dom' => 25, 'set_1_ext' => 20, 'set_2_dom' => 20, 'set_2_ext' => 25, 'set_3_dom' => 25,
            'set_3_ext' => 23, 'set_4_dom' => 19, 'set_4_ext' => 25, 'set_5_dom' => 13, 'set_5_ext' => 15)));
        self::assertSame('aucun set', MatchMgr::score_label(array()));
    }

    public function test_la_saisie_du_score_journalise_le_detail(): void
    {
        $this->connect_as_admin();
        $this->match_manager->save(array(
            'id_match' => $this->id_match, 'code_match' => self::CODE,
            'set_1_dom' => 25, 'set_1_ext' => 20, 'set_2_dom' => 22, 'set_2_ext' => 25,
            'set_3_dom' => 25, 'set_3_ext' => 18, 'set_4_dom' => 25, 'set_4_ext' => 21,
            'set_5_dom' => 0, 'set_5_ext' => 0, 'referee' => 'BOTH',
        ));
        self::assertSame('Match MJRNL_01 modifié : score 3-1 (25-20, 22-25, 25-18, 25-21), '
            . 'arbitrage : les deux équipes', $this->last_comment());

        $this->match_manager->save(array('id_match' => $this->id_match, 'code_match' => self::CODE, 'referee' => 'BOTH'));
        self::assertSame('Match MJRNL_01 enregistré sans changement', $this->last_comment());
    }

    public function test_date_et_reception_inversee_sont_decrites(): void
    {
        $before = array('code_match' => self::CODE, 'id_equipe_dom' => 1, 'id_equipe_ext' => 2, 'date_reception' => '15/01/2031');
        $after = array('code_match' => self::CODE, 'id_equipe_dom' => 2, 'id_equipe_ext' => 1, 'date_reception' => '22/01/2031');
        self::assertSame('Match MJRNL_01 modifié : date 15/01/2031 → 22/01/2031, réception inversée',
            MatchMgr::describe_match_changes($before, $after));
    }

    public function test_le_journal_reprend_les_actions_du_match_et_seulement_elles(): void
    {
        foreach (array(
                     "Présents de mjrnl team dom : mjrnl team dom ajoute A, B — match MJRNL_01",
                     "Fiche équipes signée pour mjrnl team dom — match MJRNL_01",
                     "Match MJRNL_01 modifié : score 3-0 (25-10, 25-11, 25-12)",
                     "Report demandé par mjrnl team ext pour le match MJRNL_01, raison: gymnase",
                     "Fiche équipes signée pour un autre — match MJRNL_011",
                 ) as $comment) {
            $this->sql->execute("INSERT INTO activity SET comment = ?, activity_date = NOW(), id_team = ?", array(
                array('type' => 's', 'value' => $comment),
                array('type' => 'i', 'value' => $this->teams['dom']),
            ));
        }
        $this->connect_as_admin();
        $journal = $this->match_manager->get_match_journal($this->id_match);
        self::assertSame(self::CODE, $journal['code_match']);
        self::assertSame(array('players', 'signature', 'score', 'report'),
            array_column($journal['events'], 'type'), 'le code MJRNL_011 ne doit pas en faire partie');
        self::assertSame('mjrnl team dom', $journal['events'][0]['team']);
        self::assertMatchesRegularExpression('/^\d{2}:\d{2}:\d{2}$/', $journal['events'][0]['time']);
    }

    private function add_email(string $subject, string $code, string $date): void
    {
        $this->sql->execute(
            "INSERT INTO emails SET from_email = '', to_email = '', cc = '', bcc = '', subject = ?, body = ?,
                creation_date = ?",
            array(
                array('type' => 's', 'value' => "[UFOLEP13VOLLEY] $subject"),
                array('type' => 's', 'value' => "<p>Signature du match $code via le site internet.</p>"),
                array('type' => 's', 'value' => $date),
            ));
    }

    /**
     * Avant le 18/11/2026, les signatures n'étaient pas journalisées : on les
     * reprend des emails envoyés, avec l'équipe qui a signé en premier, puis
     * l'autre pour le second email.
     */
    public function test_les_signatures_anciennes_sont_reprises_des_emails(): void
    {
        $this->add_email('Fiches équipes signées par mjrnl team ext', self::CODE, '2026-11-09 16:04:06');
        $this->add_email('Fiches équipes signées', self::CODE, '2026-11-09 16:32:04');
        $this->add_email('Feuille de match signée par mjrnl team dom', self::CODE, '2026-11-09 16:32:43');
        $this->add_email('Feuille de match signée, questionnaire', self::CODE, '2026-11-09 17:04:59');
        $this->add_email('Feuille de match signée par mjrnl team dom', 'MJRNL_011', '2026-11-09 16:40:00');
        $this->sql->execute("INSERT INTO activity SET comment = ?, activity_date = '2026-11-09 16:32:36'", array(
            array('type' => 's', 'value' => 'Le match MJRNL_01 a ete modifie')));

        $this->connect_as_admin();
        $events = $this->match_manager->get_match_journal($this->id_match)['events'];
        self::assertSame(array(
            'Fiche équipes signée pour mjrnl team ext',
            'Fiche équipes signée pour mjrnl team dom (les deux équipes ont signé)',
            'Le match MJRNL_01 a ete modifie',
            'Feuille de match signée pour mjrnl team dom',
            'Feuille de match signée pour mjrnl team ext (les deux équipes ont signé)',
        ), array_column($events, 'comment'));
        self::assertSame(array('email', 'email', 'activity', 'email', 'email'), array_column($events, 'source'));
        self::assertSame('players', MatchMgr::journal_type('Les présents ont été renseignés pour le match MJRNL_01'));
        self::assertSame('mjrnl team ext', $events[0]['team']);
        self::assertSame('16:04:06', $events[0]['time']);
        self::assertNull($events[0]['login']);
    }

    public function test_les_emails_ne_doublonnent_pas_une_signature_journalisee(): void
    {
        $this->add_email('Fiches équipes signées par mjrnl team ext', self::CODE, '2026-12-01 20:00:01');
        $this->sql->execute("INSERT INTO activity SET comment = ?, activity_date = '2026-12-01 20:00:00'", array(
            array('type' => 's', 'value' => 'Fiche équipes signée pour mjrnl team ext — match MJRNL_01')));

        $this->connect_as_admin();
        $events = $this->match_manager->get_match_journal($this->id_match)['events'];
        self::assertSame(array('activity'), array_column($events, 'source'));
    }

    public function test_une_signature_simultanee_des_deux_equipes(): void
    {
        $this->add_email('Fiches équipes signées', self::CODE, '2026-11-09 16:32:04');
        $this->connect_as_admin();
        $events = $this->match_manager->get_match_journal($this->id_match)['events'];
        self::assertSame(array('Fiche équipes signée par les deux équipes'), array_column($events, 'comment'));
        self::assertNull($events[0]['team']);
    }

    public function test_le_journal_est_reserve_a_la_commission(): void
    {
        $this->connect_as_team_leader($this->teams['dom']);
        try {
            $this->match_manager->get_match_journal($this->id_match);
            self::fail('le journal aurait dû être refusé à un responsable d\'équipe');
        } catch (Exception $e) {
            self::assertSame(403, $e->getCode());
        }
    }
}
