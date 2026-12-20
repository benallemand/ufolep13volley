<?php

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/MatchMgr.php';
require_once __DIR__ . '/../classes/ReadOnlySession.php';

/**
 * Temps de chargement de la page d'accueil.
 *
 *  - `ReadOnlySession` : les lectures publiques lisent la session sans la
 *    verrouiller, pour que les appels parallèles d'une page ne s'attendent
 *    plus ; les écritures (UserManager) et les POST gardent le verrou ;
 *  - `getLastResultsSummary` : les derniers résultats de la home, réduits aux
 *    colonnes affichées et à six lignes.
 *
 * Le test crée son club, ses deux équipes et son match, et les supprime.
 */
class HomeLoadingTest extends UfolepTestCase
{
    private int $id_club;
    private int $id_dom;
    private int $id_ext;
    private string $code_match;

    protected function setUp(): void
    {
        parent::setUp();
        $suffixe = 'HOME_' . uniqid();
        $this->sql->execute("INSERT INTO clubs (nom) VALUES (?)", [['type' => 's', 'value' => $suffixe]]);
        $this->id_club = (int)$this->sql->execute("SELECT LAST_INSERT_ID() AS id")[0]['id'];
        $this->id_dom = $this->creerEquipe("Dom $suffixe");
        $this->id_ext = $this->creerEquipe("Ext $suffixe");
        $this->code_match = 'HOME' . substr($suffixe, -8);
    }

    protected function tearDown(): void
    {
        $this->sql->execute("DELETE FROM matches WHERE code_match = ?",
            [['type' => 's', 'value' => $this->code_match]]);
        $this->sql->execute("DELETE FROM equipes WHERE id_equipe IN (?, ?)", [
            ['type' => 'i', 'value' => $this->id_dom],
            ['type' => 'i', 'value' => $this->id_ext],
        ]);
        $this->sql->execute("DELETE FROM clubs WHERE id = ?", [['type' => 'i', 'value' => $this->id_club]]);
    }

    private function creerEquipe(string $nom): int
    {
        $this->sql->execute(
            "INSERT INTO equipes (nom_equipe, code_competition, id_club) VALUES (?, 'm', ?)",
            [['type' => 's', 'value' => $nom], ['type' => 'i', 'value' => $this->id_club]]
        );
        return (int)$this->sql->execute("SELECT LAST_INSERT_ID() AS id")[0]['id'];
    }

    public function test_les_lectures_publiques_seules_lisent_la_session_sans_verrou(): void
    {
        self::assertTrue(ReadOnlySession::eligible('GET', 'matchmgr', 'public'));
        // écriture possible ou réservée : le verrou reste
        self::assertFalse(ReadOnlySession::eligible('POST', 'matchmgr', 'public'));
        self::assertFalse(ReadOnlySession::eligible('GET', 'matchmgr', 'connected'));
        self::assertFalse(ReadOnlySession::eligible('GET', 'matchmgr', 'admin'));
        // toutes les écritures de session sont dans UserManager (logout est un GET public)
        self::assertFalse(ReadOnlySession::eligible('GET', 'usermanager', 'public'));
    }

    public function test_le_gestionnaire_ressert_la_session_et_n_ecrit_rien(): void
    {
        $payload = serialize(['id_user' => 7, 'login' => 'test']);
        $handler = new ReadOnlySessionHandler($payload);

        self::assertTrue($handler->open('/tmp', 'PHPSESSID'));
        self::assertSame($payload, $handler->read('nimporte-quel-id'));
        self::assertTrue($handler->write('id', serialize(['id_user' => 99])));
        // l'écriture est ignorée : la lecture suivante rend toujours la session d'origine
        self::assertSame($payload, $handler->read('id'));
        self::assertTrue($handler->destroy('id'));
        self::assertTrue($handler->close());
    }

    public function test_derniers_resultats_de_la_home_reduits_aux_colonnes_affichees(): void
    {
        $this->sql->execute(
            "INSERT INTO matches (code_match, code_competition, division, id_equipe_dom, id_equipe_ext,
                                  date_reception, match_status,
                                  set_1_dom, set_1_ext, set_2_dom, set_2_ext, set_3_dom, set_3_ext)
             VALUES (?, 'm', '1', ?, ?, CURDATE(), 'CONFIRMED', 25, 20, 25, 18, 25, 22)",
            [
                ['type' => 's', 'value' => $this->code_match],
                ['type' => 'i', 'value' => $this->id_dom],
                ['type' => 'i', 'value' => $this->id_ext],
            ]
        );

        $rows = (new MatchMgr())->getLastResultsSummary();

        self::assertLessThanOrEqual(6, count($rows));
        $index = array_search($this->code_match, array_column($rows, 'code_match'), true);
        self::assertNotFalse($index, 'un match joué aujourd\'hui fait partie des plus récents');
        $row = $rows[$index];
        self::assertEqualsCanonicalizing([
            'id_match', 'code_match', 'code_competition', 'libelle_competition', 'division',
            'equipe_dom', 'equipe_ext', 'score_equipe_dom', 'score_equipe_ext',
            'date_reception', 'heure_reception',
        ], array_keys($row));
        self::assertSame(3, (int)$row['score_equipe_dom']);
        self::assertSame(0, (int)$row['score_equipe_ext']);
    }
}
