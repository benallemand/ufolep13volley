<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/SqlManager.php';
require_once __DIR__ . '/../classes/MatchMgr.php';

/**
 * Workflow de report : qui peut demander, accepter, refuser un report et en
 * donner la date, et dans quel état du match.
 *
 * Les quatre actions répondaient 403 (absentes de `rest/access.php`) ; avant de
 * les rouvrir, `MatchMgr::assert_report_action_allowed()` impose les règles de
 * `utils/reportUtils.js` : l'équipe de la session joue le match, on accepte ou
 * refuse la demande de l'adversaire (pas la sienne), seule l'équipe qui a
 * accepté donne la date, jamais une fois le score saisi. La commission peut
 * refuser un report sans jouer le match.
 *
 * Deux matchs de test : A (équipe 1 à domicile contre équipe 2) et B (équipe 3
 * contre équipe 4), qui sert d'équipe étrangère au match A.
 *
 * Pas de @dataProvider (incompatible avec le constructeur de UfolepTestCase) :
 * des boucles.
 */
class ReportWorkflowAccessTest extends UfolepTestCase
{
    private const CODE_A = 'RPTACC_A';
    private const CODE_B = 'RPTACC_B';
    private const ACTIONS = array('askForReport', 'acceptReport', 'refuseReport', 'giveReportDate');

    private MatchMgr $match_manager;
    /** @var int[] équipes 1 à 4 */
    private array $teams = array();

    protected function setUp(): void
    {
        parent::setUp();
        $this->match_manager = new MatchMgr();
        $this->delete_test_data();
        $this->sql->execute("INSERT INTO competitions SET code_competition = 'ur', libelle = 'report access tests', id_compet_maitre = 'ur'");
        for ($i = 1; $i <= 4; $i++) {
            $id_club = $this->sql->execute("INSERT INTO clubs SET nom = 'rptacc club $i'");
            $this->teams[$i] = $this->sql->execute(
                "INSERT INTO equipes SET code_competition = 'ur', nom_equipe = 'rptacc team $i', id_club = ?",
                array(array('type' => 'i', 'value' => $id_club)));
            // un responsable joignable (emails du workflow) et une ligne de
            // classement (compteur de reports)
            $id_player = $this->sql->execute(
                "INSERT INTO joueurs SET nom = 'Rptacc', prenom = 'Resp $i', sexe = 'M', email = ?, id_club = ?",
                array(
                    array('type' => 's', 'value' => "rptacc_$i@test.fr"),
                    array('type' => 'i', 'value' => $id_club),
                ));
            $this->sql->execute("INSERT INTO joueur_equipe SET id_joueur = ?, id_equipe = ?, is_leader = 1", array(
                array('type' => 'i', 'value' => $id_player),
                array('type' => 'i', 'value' => $this->teams[$i]),
            ));
            $this->sql->execute("INSERT INTO classements SET code_competition = 'ur', division = '1', id_equipe = ?, report_count = 0",
                array(array('type' => 'i', 'value' => $this->teams[$i])));
        }
        $id_court = $this->sql->execute("INSERT INTO gymnase SET nom = 'rptacc court'");
        $this->create_match(self::CODE_A, $this->teams[1], $this->teams[2], $id_court);
        $this->create_match(self::CODE_B, $this->teams[3], $this->teams[4], $id_court);
    }

    private function create_match(string $code, int $dom, int $ext, int $id_court): void
    {
        $this->sql->execute(
            "INSERT INTO matches SET code_match = ?, code_competition = 'ur', division = '1',
                id_equipe_dom = ?, id_equipe_ext = ?, date_reception = '2031-01-15',
                id_gymnasium = ?, date_original = '2031-01-15', match_status = 'CONFIRMED'",
            array(
                array('type' => 's', 'value' => $code),
                array('type' => 'i', 'value' => $dom),
                array('type' => 'i', 'value' => $ext),
                array('type' => 'i', 'value' => $id_court),
            ));
    }

    private function delete_test_data(): void
    {
        $this->sql->execute("DELETE FROM emails WHERE subject LIKE '%RPTACC\\_%'");
        $this->sql->execute("DELETE FROM activity WHERE comment LIKE '%RPTACC\\_%' OR comment LIKE '%rptacc team %'");
        $this->sql->execute("DELETE FROM matches WHERE code_match LIKE 'RPTACC\\_%'");
        $this->sql->execute("DELETE FROM users_teams WHERE user_id IN (SELECT id FROM comptes_acces WHERE login = 'rptacc_multi')");
        $this->sql->execute("DELETE FROM comptes_acces WHERE login = 'rptacc_multi'");
        $this->sql->execute("DELETE FROM classements WHERE code_competition = 'ur'");
        $this->sql->execute("DELETE FROM joueur_equipe WHERE id_joueur IN (SELECT id FROM joueurs WHERE nom = 'Rptacc')");
        $this->sql->execute("DELETE FROM joueurs WHERE nom = 'Rptacc'");
        $this->sql->execute("DELETE FROM equipes WHERE nom_equipe LIKE 'rptacc team %'");
        $this->sql->execute("DELETE FROM clubs WHERE nom LIKE 'rptacc club %'");
        $this->sql->execute("DELETE FROM gymnase WHERE nom = 'rptacc court'");
        $this->sql->execute("DELETE FROM competitions WHERE code_competition = 'ur'");
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        parent::tearDown();
    }

    private function set_match_state(string $report_status, string $match_status = 'CONFIRMED', bool $score_filled = false): void
    {
        $sets = $score_filled ? 25 : 0;
        $this->sql->execute(
            "UPDATE matches SET report_status = ?, match_status = ?,
                set_1_dom = ?, set_2_dom = ?, set_3_dom = ?
             WHERE code_match = ?",
            array(
                array('type' => 's', 'value' => $report_status),
                array('type' => 's', 'value' => $match_status),
                array('type' => 'i', 'value' => $sets),
                array('type' => 'i', 'value' => $sets),
                array('type' => 'i', 'value' => $sets),
                array('type' => 's', 'value' => self::CODE_A),
            ));
    }

    /**
     * Tout ce qu'une action de report peut écrire : statut, date, compteurs.
     */
    private function match_state(): array
    {
        $match = $this->sql->execute(
            "SELECT report_status, date_reception FROM matches WHERE code_match = ?",
            array(array('type' => 's', 'value' => self::CODE_A)));
        $counts = $this->sql->execute(
            "SELECT id_equipe, report_count FROM classements WHERE code_competition = 'ur' ORDER BY id_equipe");
        return array('match' => $match[0], 'report_counts' => $counts);
    }

    private function call_action(string $action): void
    {
        switch ($action) {
            case 'askForReport':
                $this->match_manager->askForReport(self::CODE_A, 'ut');
                break;
            case 'acceptReport':
                $this->match_manager->acceptReport(self::CODE_A);
                break;
            case 'refuseReport':
                $this->match_manager->refuseReport(self::CODE_A, 'ut');
                break;
            case 'giveReportDate':
                $this->match_manager->giveReportDate(self::CODE_A, '15/06/2031');
                break;
        }
    }

    /**
     * L'action doit être refusée avec ce message, et ne rien écrire.
     */
    private function assert_refused(string $action, string $expected_message, string $label): void
    {
        $before = $this->match_state();
        try {
            $this->call_action($action);
            self::fail("$label : l'action aurait dû être refusée");
        } catch (Exception $e) {
            self::assertStringContainsString($expected_message, $e->getMessage(), "$label : " . $e->getMessage());
        }
        self::assertSame($before, $this->match_state(), "$label a écrit malgré le refus");
    }

    /**
     * Le garde seul, sans les écritures ni les emails qui suivent.
     */
    private function guard(string $action): ?int
    {
        $match = $this->match_manager->get_match_by_code_match(self::CODE_A);
        $method = new ReflectionMethod(MatchMgr::class, 'assert_report_action_allowed');
        return $method->invoke($this->match_manager, $action, $match);
    }

    /**
     * L'état dans lequel chaque action est légitime pour l'une des équipes :
     * le refus observé ne doit donc venir que de l'appartenance au match.
     */
    private static function state_valid_for(string $action): string
    {
        return array(
            'askForReport' => 'NOT_ASKED',
            'acceptReport' => 'ASKED_BY_DOM',
            'refuseReport' => 'ASKED_BY_DOM',
            'giveReportDate' => 'ACCEPTED_BY_DOM',
        )[$action];
    }

    // --- Appartenance au match

    public function test_une_equipe_hors_du_match_ne_peut_rien_faire(): void
    {
        foreach (self::ACTIONS as $action) {
            $this->set_match_state(self::state_valid_for($action));
            $this->connect_as_team_leader($this->teams[3]);
            $this->assert_refused($action, "Seul le responsable d'une des deux équipes", "$action (équipe 3)");
        }
    }

    public function test_une_session_sans_role_responsable_est_refusee(): void
    {
        foreach (self::ACTIONS as $action) {
            $this->set_match_state(self::state_valid_for($action));
            // l'équipe du match en session, mais pas le rôle
            $this->connect_as_team_leader($this->teams[2]);
            $_SESSION['is_team_leader'] = false;
            $this->assert_refused($action, "Seul le responsable d'une des deux équipes", "$action (sans rôle)");
        }
    }

    public function test_la_commission_ne_peut_que_refuser(): void
    {
        foreach (array('askForReport', 'acceptReport', 'giveReportDate') as $action) {
            $this->set_match_state(self::state_valid_for($action));
            $this->connect_as_admin();
            $this->assert_refused($action, "Seul le responsable d'une des deux équipes", "$action (admin)");
        }
        // refuser : oui, sans jouer le match, une demande en cours (#498)
        foreach (array('ASKED_BY_DOM', 'ASKED_BY_EXT', 'ACCEPTED_BY_DOM', 'ACCEPTED_BY_EXT') as $report_status) {
            $this->set_match_state($report_status);
            $this->connect_as_admin();
            self::assertNull($this->guard('refuseReport'), "refus de la commission en $report_status");
        }
    }

    /**
     * Avant #498, la commission refusait sans condition d'état : sans
     * demande, une demande déjà refusée (statut réécrit, second email), après
     * le score.
     */
    public function test_la_commission_ne_refuse_qu_une_demande_en_cours(): void
    {
        foreach (array('NOT_ASKED', 'REFUSED_BY_DOM', 'REFUSED_BY_EXT', 'REFUSED_BY_ADMIN') as $report_status) {
            $this->set_match_state($report_status);
            $this->connect_as_admin();
            $this->assert_refused('refuseReport', "Aucune demande de report en cours", "commission en $report_status");
        }
        $this->set_match_state('ASKED_BY_DOM', 'CONFIRMED', true);
        $this->connect_as_admin();
        $this->assert_refused('refuseReport', "score de ce match est déjà saisi", "commission, score saisi");
    }

    public function test_la_commission_ne_refuse_plus_un_report_dont_la_date_est_transmise(): void
    {
        $this->set_match_state('ACCEPTED_BY_DOM');
        $this->add_activity("Date de report transmise par rptacc team 1 pour le match " . self::CODE_A, $this->teams[1]);
        $this->connect_as_admin();
        $this->assert_refused('refuseReport', "nouvelle date de ce match est déjà transmise", "commission, date transmise");
    }

    public function test_le_motif_d_une_demande_ou_d_un_refus_est_obligatoire(): void
    {
        $cas = array(
            array('askForReport', 'NOT_ASKED', fn() => $this->connect_as_team_leader($this->teams[2])),
            array('refuseReport', 'ASKED_BY_EXT', fn() => $this->connect_as_team_leader($this->teams[1])),
            array('refuseReport', 'ASKED_BY_EXT', fn() => $this->connect_as_admin()),
        );
        foreach ($cas as [$action, $report_status, $connect]) {
            $this->set_match_state($report_status);
            $connect();
            $before = $this->match_state();
            try {
                $this->match_manager->$action(self::CODE_A, "  \n ");
                self::fail("$action sans motif aurait dû être refusé");
            } catch (Exception $e) {
                self::assertStringContainsString("Le motif est obligatoire", $e->getMessage());
                self::assertSame(400, $e->getCode());
            }
            self::assertSame($before, $this->match_state(), "$action sans motif a écrit");
        }
    }

    public function test_un_admin_responsable_du_match_refuse_au_nom_de_son_equipe(): void
    {
        $this->set_match_state('ASKED_BY_EXT');
        $this->connect_as_team_leader($this->teams[1]);
        $_SESSION['is_admin'] = true;
        self::assertSame($this->teams[1], $this->guard('refuseReport'));
    }

    // --- Responsable de plusieurs équipes (#421)

    /**
     * Un compte responsable des équipes données (users_teams), en session sur
     * l'équipe courante donnée.
     */
    private function connect_as_multi_team_leader(array $team_numbers, int $current_team_number): void
    {
        $this->sql->execute("DELETE FROM users_teams WHERE user_id IN (SELECT id FROM comptes_acces WHERE login = 'rptacc_multi')");
        $this->sql->execute("DELETE FROM comptes_acces WHERE login = 'rptacc_multi'");
        $id_user = $this->sql->execute(
            "INSERT INTO comptes_acces SET login = 'rptacc_multi', email = 'rptacc_multi@ufolep.test'");
        foreach ($team_numbers as $number) {
            $this->sql->execute("INSERT INTO users_teams SET user_id = ?, team_id = ?", array(
                array('type' => 'i', 'value' => $id_user),
                array('type' => 'i', 'value' => $this->teams[$number]),
            ));
        }
        $this->connect_as_team_leader($this->teams[$current_team_number]);
        $_SESSION['id_user'] = $id_user;
    }

    public function test_un_responsable_agit_pour_son_equipe_du_match_meme_si_ce_n_est_pas_l_equipe_courante(): void
    {
        // équipe courante : la 3, hors du match ; son autre équipe, la 2, le joue
        $this->set_match_state('ASKED_BY_DOM');
        $this->connect_as_multi_team_leader(array(2, 3), 3);
        self::assertSame($this->teams[2], $this->guard('acceptReport'));
    }

    public function test_responsable_des_deux_equipes_du_match_il_doit_choisir_l_equipe(): void
    {
        $this->set_match_state('NOT_ASKED');
        $this->connect_as_multi_team_leader(array(1, 2, 3), 3);
        $this->assert_refused('askForReport', "responsable des deux équipes de ce match",
            "derby, équipe courante hors du match");
        // l'équipe courante tranche
        $this->connect_as_multi_team_leader(array(1, 2), 2);
        self::assertSame($this->teams[2], $this->guard('askForReport'));
    }

    public function test_les_equipes_du_compte_ne_jouant_pas_le_match_ne_donnent_aucun_droit(): void
    {
        $this->set_match_state('NOT_ASKED');
        $this->connect_as_multi_team_leader(array(3, 4), 3);
        $this->assert_refused('askForReport', "Seul le responsable d'une des deux équipes", "équipes 3 et 4");
    }

    // --- États

    public function test_accepter_ou_refuser_exige_une_demande_de_l_adversaire(): void
    {
        // l'équipe 1 reçoit : seule une demande de l'équipe 2 (ASKED_BY_EXT) se traite
        $interdits = array('NOT_ASKED', 'ASKED_BY_DOM', 'ACCEPTED_BY_DOM', 'ACCEPTED_BY_EXT',
            'REFUSED_BY_DOM', 'REFUSED_BY_EXT', 'REFUSED_BY_ADMIN');
        foreach (array('acceptReport', 'refuseReport') as $action) {
            foreach ($interdits as $report_status) {
                $this->set_match_state($report_status);
                $this->connect_as_team_leader($this->teams[1]);
                $this->assert_refused($action, "Aucune demande de report de l'équipe adverse",
                    "$action en $report_status (domicile)");
            }
            // et symétriquement pour l'équipe 2
            $this->set_match_state('ASKED_BY_EXT');
            $this->connect_as_team_leader($this->teams[2]);
            $this->assert_refused($action, "Aucune demande de report de l'équipe adverse",
                "$action de sa propre demande (extérieur)");
        }
    }

    public function test_un_report_ne_se_demande_qu_une_fois(): void
    {
        foreach (array('ASKED_BY_DOM', 'ASKED_BY_EXT', 'ACCEPTED_BY_DOM', 'REFUSED_BY_EXT', 'REFUSED_BY_ADMIN') as $report_status) {
            $this->set_match_state($report_status);
            $this->connect_as_team_leader($this->teams[2]);
            $this->assert_refused('askForReport', "Un report a déjà été demandé", "askForReport en $report_status");
        }
    }

    public function test_seule_l_equipe_qui_a_accepte_donne_la_date(): void
    {
        $cas = array(
            // l'équipe 1 a accepté : ce n'est pas à l'équipe 2 de donner la date
            array('ACCEPTED_BY_DOM', 2),
            array('ACCEPTED_BY_EXT', 1),
            // pas encore accepté
            array('ASKED_BY_EXT', 1),
            array('NOT_ASKED', 1),
            array('REFUSED_BY_DOM', 1),
        );
        foreach ($cas as [$report_status, $team]) {
            $this->set_match_state($report_status);
            $this->connect_as_team_leader($this->teams[$team]);
            $this->assert_refused('giveReportDate', "Seule l'équipe qui a accepté le report",
                "giveReportDate en $report_status (équipe $team)");
        }
    }

    public function test_un_match_au_score_saisi_ne_se_reporte_plus(): void
    {
        $cas = array(
            array('askForReport', 'NOT_ASKED', 1),
            array('acceptReport', 'ASKED_BY_EXT', 1),
            array('refuseReport', 'ASKED_BY_EXT', 1),
            array('giveReportDate', 'ACCEPTED_BY_DOM', 1),
        );
        foreach ($cas as [$action, $report_status, $team]) {
            $this->set_match_state($report_status, 'CONFIRMED', true);
            $this->connect_as_team_leader($this->teams[$team]);
            $this->assert_refused($action, "score de ce match est déjà saisi", "$action (score saisi)");
        }
    }

    public function test_un_match_non_confirme_ne_se_reporte_pas(): void
    {
        foreach (self::ACTIONS as $action) {
            $this->set_match_state(self::state_valid_for($action), 'ARCHIVED');
            $this->connect_as_team_leader($this->teams[1]);
            $this->assert_refused($action, "Seuls les matchs confirmés", "$action (archivé)");
        }
        // la commission non plus
        $this->set_match_state('ASKED_BY_DOM', 'ARCHIVED');
        $this->connect_as_admin();
        $this->assert_refused('refuseReport', "Seuls les matchs confirmés", "refuseReport (admin, archivé)");
    }

    public function test_les_etats_attendus_sont_acceptes(): void
    {
        $cas = array(
            array('askForReport', 'NOT_ASKED', 1),
            array('askForReport', 'NOT_ASKED', 2),
            array('acceptReport', 'ASKED_BY_EXT', 1),
            array('acceptReport', 'ASKED_BY_DOM', 2),
            array('refuseReport', 'ASKED_BY_EXT', 1),
            array('refuseReport', 'ASKED_BY_DOM', 2),
            array('giveReportDate', 'ACCEPTED_BY_DOM', 1),
            array('giveReportDate', 'ACCEPTED_BY_EXT', 2),
        );
        foreach ($cas as [$action, $report_status, $team]) {
            $this->set_match_state($report_status);
            $this->connect_as_team_leader($this->teams[$team]);
            self::assertSame($this->teams[$team], $this->guard($action), "$action en $report_status (équipe $team)");
        }
    }

    // --- De bout en bout

    /**
     * Le cas signalé : accepter la demande de l'adversaire passe, et le report
     * est compté à l'équipe qui l'a demandé.
     */
    public function test_accepter_la_demande_de_l_adversaire_compte_le_report_au_demandeur(): void
    {
        $this->set_match_state('ASKED_BY_EXT');
        $this->connect_as_team_leader($this->teams[1]);
        // les gabarits d'email sont lus en `../templates/…`, relatif à rest/
        $cwd = getcwd();
        chdir(__DIR__ . '/../rest');
        try {
            self::assertTrue($this->match_manager->acceptReport(self::CODE_A));
        } finally {
            chdir($cwd);
        }
        $state = $this->match_state();
        self::assertSame('ACCEPTED_BY_DOM', $state['match']['report_status']);
        $counts = array_column($state['report_counts'], 'report_count', 'id_equipe');
        self::assertSame(0, (int)$counts[$this->teams[1]]);
        self::assertSame(1, (int)$counts[$this->teams[2]]);
    }

    // --- Refus de la commission et chronologie (#498)

    /** Les gabarits d'email sont lus en `../templates/…`, relatif à rest/. */
    private function in_rest_dir(callable $fn): mixed
    {
        $cwd = getcwd();
        chdir(__DIR__ . '/../rest');
        try {
            return $fn();
        } finally {
            chdir($cwd);
        }
    }

    private function add_activity(string $comment, ?int $id_team = null, string $date = 'NOW()'): void
    {
        $this->sql->execute("INSERT INTO activity SET comment = ?, id_team = ?, activity_date = $date", array(
            array('type' => 's', 'value' => $comment),
            array('type' => 'i', 'value' => $id_team),
        ));
    }

    private function id_match_a(): int
    {
        return (int)$this->sql->execute("SELECT id_match FROM matches WHERE code_match = ?",
            array(array('type' => 's', 'value' => self::CODE_A)))[0]['id_match'];
    }

    /**
     * Le cas signalé : les équipes se sont mises d'accord, la commission
     * refuse. Le report n'a pas lieu : il ne compte plus au demandeur.
     */
    public function test_la_commission_refuse_un_report_accepte_et_le_decompte(): void
    {
        $this->set_match_state('ASKED_BY_EXT');
        $this->connect_as_team_leader($this->teams[1]);
        $this->in_rest_dir(fn() => $this->match_manager->acceptReport(self::CODE_A));
        $this->connect_as_admin();
        self::assertTrue($this->in_rest_dir(
            fn() => $this->match_manager->refuseReport(self::CODE_A, 'hors délai')));
        $state = $this->match_state();
        self::assertSame('REFUSED_BY_ADMIN', $state['match']['report_status']);
        $counts = array_column($state['report_counts'], 'report_count', 'id_equipe');
        self::assertSame(0, (int)$counts[$this->teams[2]], "le report ne compte plus à l'équipe 2");
        $emails = $this->sql->execute("SELECT to_email, body FROM emails WHERE subject = ?", array(
            array('type' => 's', 'value' => "[UFOLEP13VOLLEY]Refus de report par la commission pour le match " . self::CODE_A)));
        self::assertCount(1, $emails);
        self::assertStringContainsString('rptacc_1@test.fr', $emails[0]['to_email']);
        self::assertStringContainsString('rptacc_2@test.fr', $emails[0]['to_email']);
        self::assertStringContainsString('hors délai', $emails[0]['body']);
    }

    public function test_la_chronologie_reprend_chaque_etape_du_report(): void
    {
        // l'équipe 2 demande, l'équipe 1 accepte et transmet la date
        $this->connect_as_multi_team_leader(array(2), 2);
        $this->in_rest_dir(fn() => $this->match_manager->askForReport(self::CODE_A, "gymnase fermé\npour travaux"));
        $this->connect_as_team_leader($this->teams[1]);
        $this->in_rest_dir(fn() => $this->match_manager->acceptReport(self::CODE_A));
        $this->in_rest_dir(fn() => $this->match_manager->giveReportDate(self::CODE_A, '15/06/2031'));

        $this->connect_as_admin();
        $history = $this->match_manager->get_report_history($this->id_match_a());
        self::assertSame('ACCEPTED_BY_DOM', $history['report_status']);
        self::assertSame('15/01/2031', $history['date_original']);
        self::assertSame('15/06/2031', $history['date_reception']);
        self::assertTrue($history['date_given']);
        self::assertSame(array('ask', 'accept', 'date'), array_column($history['events'], 'event'));
        [$ask, $accept, $date] = $history['events'];
        self::assertSame('rptacc team 2(ur)', $ask['actor'], 'nom d équipe de getTeamName, comme dans les emails');
        self::assertSame('ext', $ask['side']);
        self::assertSame("gymnase fermé\npour travaux", $ask['reason']);
        self::assertSame('rptacc_multi', $ask['login'], "la commission voit le compte qui a agi");
        self::assertSame('rptacc team 1(ur)', $accept['actor']);
        self::assertSame('dom', $accept['side']);
        self::assertNull($accept['reason']);
        self::assertSame('15/06/2031', $date['report_date']);
        self::assertSame('15/01/2031', $date['previous_date']);
        self::assertRegExp('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}$#', $ask['date']);

        // une équipe du match la voit aussi, sans les comptes
        $this->connect_as_team_leader($this->teams[2]);
        $history = $this->match_manager->get_report_history($this->id_match_a());
        self::assertCount(3, $history['events']);
        self::assertNull($history['events'][0]['login']);
    }

    public function test_la_chronologie_trace_le_refus_de_la_commission(): void
    {
        $this->set_match_state('ASKED_BY_DOM');
        $this->connect_as_admin();
        $this->in_rest_dir(fn() => $this->match_manager->refuseReport(self::CODE_A, 'limite de reports atteinte'));
        $history = $this->match_manager->get_report_history($this->id_match_a());
        self::assertSame('REFUSED_BY_ADMIN', $history['report_status']);
        self::assertCount(1, $history['events']);
        self::assertSame('refuse_admin', $history['events'][0]['event']);
        self::assertNull($history['events'][0]['actor']);
        self::assertNull($history['events'][0]['side']);
        self::assertSame('limite de reports atteinte', $history['events'][0]['reason']);
    }

    public function test_la_chronologie_est_reservee_a_la_commission_et_aux_equipes_du_match(): void
    {
        foreach (array(
                     'équipe 3' => fn() => $this->connect_as_team_leader($this->teams[3]),
                     'sans rôle' => function () {
                         $this->connect_as_team_leader($this->teams[1]);
                         $_SESSION['is_team_leader'] = false;
                     },
                 ) as $label => $connect) {
            $connect();
            try {
                $this->match_manager->get_report_history($this->id_match_a());
                self::fail("$label : la chronologie aurait dû être refusée");
            } catch (Exception $e) {
                self::assertSame(403, $e->getCode(), "$label : " . $e->getMessage());
            }
        }
    }

    /**
     * Avant #498, le journal ne gardait ni le motif de la demande ni la date
     * transmise : on les reprend des emails envoyés au même moment. Et une
     * étape d'un autre match dont le code commence pareil n'y figure pas.
     */
    public function test_la_chronologie_reprend_motif_et_date_des_emails_pour_les_anciennes_demandes(): void
    {
        $code = self::CODE_A;
        $this->add_activity("Report demandé par rptacc team 2 pour le match $code", $this->teams[2], "'2030-11-02 10:00:00'");
        $this->add_activity("Date de report transmise par rptacc team 1 pour le match $code", $this->teams[1], "'2030-11-03 18:00:00'");
        $this->add_activity("Report demandé par rptacc team 2 pour le match {$code}2, raison: autre match", $this->teams[2]);
        $emails = array(
            array("[UFOLEP13VOLLEY]Demande de report de rptacc team 2 pour le match $code",
                "<p>La raison avancée est la suivante: Gymnase &amp; neige.<br></p>", '2030-11-02 10:00:01'),
            array("[UFOLEP13VOLLEY]Transmission de date de report de rptacc team 1 pour le match $code",
                "La nouvelle date pour le match est le: 20/02/2031 (format dd/mm/aaaa).<br>", '2030-11-03 18:00:02'),
        );
        foreach ($emails as [$subject, $body, $date]) {
            $this->sql->execute("INSERT INTO emails SET from_email = 'x', to_email = 'x', cc = '', bcc = '',
                subject = ?, body = ?, creation_date = ?, sending_status = 'DONE'", array(
                array('type' => 's', 'value' => $subject),
                array('type' => 's', 'value' => $body),
                array('type' => 's', 'value' => $date),
            ));
        }
        $this->connect_as_admin();
        $history = $this->match_manager->get_report_history($this->id_match_a());
        self::assertSame(array('ask', 'date'), array_column($history['events'], 'event'));
        self::assertSame('Gymnase & neige', $history['events'][0]['reason']);
        self::assertSame('02/11/2030 10:00', $history['events'][0]['date']);
        self::assertSame('20/02/2031', $history['events'][1]['report_date']);
        self::assertNull($history['events'][1]['previous_date']);
    }
}
