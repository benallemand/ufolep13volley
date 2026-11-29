<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/SqlManager.php';
require_once __DIR__ . '/../classes/Emails.php';

/**
 * Issue #526 — formulaire de contact.
 *
 * Le message part de l'adresse du site vers contact@, avec l'adresse du
 * visiteur en Reply-To ; champ piège, durée minimale et plafonds d'envois
 * écartent les robots. L'envoi réel dépend de l'environnement : on vérifie la
 * ligne de la table `emails`.
 */
class ContactFormTest extends UfolepTestCase
{
    private const DOMAIN = '@contact526.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->delete_test_data();
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        parent::tearDown();
    }

    private function delete_test_data(): void
    {
        $this->sql->execute("DELETE FROM emails WHERE subject LIKE '[contact]%' AND reply_to LIKE ?",
            array(array('type' => 's', 'value' => '%' . self::DOMAIN)));
    }

    private function messages(string $local): array
    {
        return $this->sql->execute(
            "SELECT * FROM emails WHERE subject LIKE '[contact]%' AND reply_to = ? ORDER BY id",
            array(array('type' => 's', 'value' => $local . self::DOMAIN)));
    }

    private function send(string $local = 'alice', string $subject = 'Question sur les licences',
                          string $message = "Bonjour,\nune question sur les licences.",
                          string $website = '', string $duration = '12'): void
    {
        (new Emails())->send_contact_message('Alice Martin', $local . self::DOMAIN, $subject, $message,
            $website, $duration);
    }

    private function assertRefused(callable $send, int $code): void
    {
        try {
            $send();
            self::fail("le message aurait dû être refusé ($code)");
        } catch (Exception $exception) {
            self::assertSame($code, $exception->getCode(), $exception->getMessage());
        }
    }

    public function test_le_message_part_vers_contact_avec_le_visiteur_en_reponse(): void
    {
        $this->send();

        $rows = $this->messages('alice');
        self::assertCount(1, $rows);
        self::assertSame(Emails::CONTACT_ADDRESS, $rows[0]['to_email']);
        self::assertSame('alice' . self::DOMAIN, $rows[0]['reply_to']);
        self::assertSame('[contact] Question sur les licences', $rows[0]['subject']);
        self::assertStringContainsString('Alice Martin', $rows[0]['body']);
        self::assertStringContainsString("Bonjour,<br />\nune question", $rows[0]['body'], 'sauts de ligne conservés');
        self::assertNotSame('TO_DO', $rows[0]['sending_status'], "l'envoi est tenté aussitôt");
    }

    public function test_la_saisie_est_echappee_et_l_objet_tient_sur_une_ligne(): void
    {
        $this->send('bob', "Objet\r\nBcc: victime@exemple.fr", '<script>alert(1)</script> un message assez long');

        $rows = $this->messages('bob');
        self::assertSame('[contact] Objet Bcc: victime@exemple.fr', $rows[0]['subject'],
            "pas de saut de ligne dans l'en-tête");
        self::assertStringNotContainsString('<script>', $rows[0]['body']);
        self::assertStringContainsString('&lt;script&gt;', $rows[0]['body']);
        self::assertSame('', $rows[0]['bcc']);
    }

    public function test_un_robot_qui_remplit_le_champ_piege_croit_avoir_envoye(): void
    {
        $this->send('robot', website: 'https://spam.example');

        self::assertCount(0, $this->messages('robot'), 'rien ne part, sans erreur pour le robot');
    }

    public function test_un_formulaire_rempli_trop_vite_est_refuse(): void
    {
        $this->assertRefused(fn() => $this->send('rapide', duration: '1'), 400);
        self::assertCount(0, $this->messages('rapide'));
    }

    public function test_les_saisies_invalides_sont_refusees(): void
    {
        $emails = new Emails();
        $this->assertRefused(fn() => $emails->send_contact_message('Alice', 'pas-une-adresse', 'Objet',
            'Un message assez long', '', '10'), 400);
        $this->assertRefused(fn() => $emails->send_contact_message('', 'x' . self::DOMAIN, 'Objet',
            'Un message assez long', '', '10'), 400);
        $this->assertRefused(fn() => $emails->send_contact_message('Alice', 'x' . self::DOMAIN, '',
            'Un message assez long', '', '10'), 400);
        $this->assertRefused(fn() => $emails->send_contact_message('Alice', 'x' . self::DOMAIN, 'Objet',
            'court', '', '10'), 400);
        self::assertCount(0, $this->messages('x'));
    }

    public function test_au_dela_du_plafond_par_adresse_les_envois_sont_refuses(): void
    {
        for ($i = 0; $i < Emails::CONTACT_MAX_PER_SENDER_PER_HOUR; $i++) {
            $this->send('insistant', "Message $i");
        }
        $this->assertRefused(fn() => $this->send('insistant', 'Encore un'), 429);
        self::assertCount(Emails::CONTACT_MAX_PER_SENDER_PER_HOUR, $this->messages('insistant'));

        $this->send('autre');
        self::assertCount(1, $this->messages('autre'), "les autres visiteurs ne sont pas bloqués");
    }

    public function test_connecte_le_message_dit_qui_ecrit(): void
    {
        $team = $this->sql->execute("SELECT id_equipe, nom_equipe FROM equipes ORDER BY id_equipe LIMIT 1")[0];
        $this->connect_as_team_leader((int)$team['id_equipe']);

        $this->send('connecte');

        $body = $this->messages('connecte')[0]['body'];
        self::assertStringContainsString('test_user', $body);
        self::assertStringContainsString(htmlspecialchars($team['nom_equipe']), $body);
    }

    public function test_les_autres_emails_gardent_contact_en_reponse(): void
    {
        $id = (int)(new Emails())->insert_email('[contact] sans reponse', '<p>corps</p>', 'x' . self::DOMAIN);
        $row = $this->sql->execute("SELECT reply_to FROM emails WHERE id = $id")[0];
        $this->sql->execute("DELETE FROM emails WHERE id = $id");
        self::assertNull($row['reply_to']);
    }
}
