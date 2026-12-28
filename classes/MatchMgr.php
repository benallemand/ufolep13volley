<?php

/**
 * Created by PhpStorm.
 * User: ballemand
 * Date: 17/02/2017
 * Time: 10:33
 */
require_once __DIR__ . '/Configuration.php';
require_once __DIR__ . '/Generic.php';
require_once __DIR__ . '/SqlManager.php';
require_once __DIR__ . '/Team.php';
require_once __DIR__ . '/Players.php';
require_once __DIR__ . '/Rank.php';
require_once __DIR__ . '/Register.php';
require_once __DIR__ . '/Competition.php';
require_once __DIR__ . '/UserManager.php';
require_once __DIR__ . '/Survey.php';
require_once __DIR__ . '/Registry.php';

class MatchMgr extends Generic
{
    /** Championnats soumis aux règles de renfort (issues #348, #349) ; les coupes n'y sont pas. */
    const REINFORCEMENT_RULE_COMPETITIONS = array('m', 'f', 'mo');

    private Survey $survey;

    private Team $team;
    private Rank $rank;
    private Registry $registry;
    private Configuration $configuration;

    /**
     * Match constructor.
     */
    public function __construct()
    {
        parent::__construct();
        $this->team = new Team();
        $this->rank = new Rank();
        $this->registry = new Registry();
        $this->survey = new Survey();
        $this->configuration = new Configuration();
        ini_set('max_execution_time', 1200);
        ini_set('memory_limit', '512M');
        ini_set('xdebug.max_nesting_level', 2000);
        $this->table_name = 'matches';
        $this->id_name = 'id_match';
    }

    /**
     * @param string|null $query
     * @param string $order
     * @return string
     */
    private function get_sql(?string $query = "1=1", string $order = "code_competition, division, STR_TO_DATE(date_reception, '%d/%m/%Y')"): string
    {
        return "SELECT m.id_match AS id, m.* FROM matchs_view m WHERE $query ORDER BY $order";
    }

    /**
     * @throws Exception
     */
    public function getMatches(
        $competition = null,
        $division = null,
        $showCertified = null,
        $showNotCertified = null,
        $showForbiddenPlayer = null,
        $showPlayedMatchesOnly = null,
        $showCertifiable = null,
        $showInProgress = null,
        $search = null
    ): array {
        $conditions = ["1=1"];

        if (!empty($competition)) {
            $competition = $this->sql_manager->escape($competition);
            $conditions[] = "m.code_competition = '$competition'";
        }

        if (!empty($division)) {
            $division = $this->sql_manager->escape($division);
            $conditions[] = "m.division = '$division'";
        }

        if ($showCertified === 'true') {
            $conditions[] = "m.certif = 1";
        }

        if ($showNotCertified === 'true') {
            $conditions[] = "m.certif != 1";
        }

        if ($showForbiddenPlayer === 'true') {
            $conditions[] = "m.has_forbidden_player = 1";
        }

        if ($showPlayedMatchesOnly === 'true') {
            $conditions[] = "m.is_match_score_filled = 1";
        }

        if ($showCertifiable === 'true') {
            $conditions[] = "m.certif = 0";
            $conditions[] = "m.has_forbidden_player = 0";
            $conditions[] = "m.is_match_score_filled = 1";
            $conditions[] = "m.is_match_player_filled = 1";
            $conditions[] = "m.is_sign_match_dom = 1";
            $conditions[] = "m.is_sign_match_ext = 1";
            $conditions[] = "m.is_sign_team_dom = 1";
            $conditions[] = "m.is_sign_team_ext = 1";
            $conditions[] = "m.is_survey_filled_dom = 1";
            $conditions[] = "m.is_survey_filled_ext = 1";
        }

        if ($showInProgress === 'true') {
            $conditions[] = "m.match_status != 'ARCHIVED'";
        }

        if (!empty($search)) {
            $search = $this->sql_manager->escape($search);
            $conditions[] = "(m.equipe_dom LIKE '%$search%' 
                OR m.equipe_ext LIKE '%$search%' 
                OR m.libelle_competition LIKE '%$search%' 
                OR m.division LIKE '%$search%' 
                OR m.code_match LIKE '%$search%')";
        }

        $query = implode(" AND ", $conditions);
        return $this->get_matches($query);
    }

    /**
     * @throws Exception
     */
    public function getToScheduleMatches($competition = null, $division = null): array
    {
        if (empty($competition) && empty($division)) {
            throw new Exception("Il faut renseigner une compétition et une division !");
        }
        return $this->registry->find_by_key("to_schedule." . $competition . "_" . $division . ".");
    }

    /**
     * @param string|null $query
     * @param string $order
     * @return array
     * @throws Exception
     */
    public function get_matches(?string $query = "1=1", string $order = "code_competition, division, STR_TO_DATE(date_reception, '%d/%m/%Y')"): array
    {
        return $this->sql_manager->execute($this->get_sql($query, $order));
    }

    /**
     * @throws Exception
     */
    public function getMesMatches()
    {
        @session_start();
        $team_id = $_SESSION['id_equipe'];
        return $this->get_matches(
            "(m.id_equipe_dom = $team_id OR m.id_equipe_ext = $team_id)
                    AND m.match_status NOT IN ('ARCHIVED')");
    }

    /**
     * Détermine la PROCHAINE action en attente pour un camp donné d'un match,
     * dans l'ordre du workflow : présents -> signer fiche -> score -> signer feuille -> sondage.
     * Reproduit la logique d'affichage de pages/components/match/MatchSummary.js.
     *
     * @param array $match Une ligne de matchs_view
     * @param string $side 'dom' ou 'ext'
     * @param bool $presentsFilled Les joueurs présents de ce camp sont-ils saisis ?
     *        (à calculer par l'appelant : is_match_player_filled de matchs_view n'est
     *        PAS fiable côté camp — il vaut 1 même pour un état d'erreur "fiche non remplie".)
     * Un forfait ne demande ni présents ni fiche équipe (#344) : il est reconnu
     * comme sur la page du match (`utils/signatureSteps.js`), par `is_forfait`
     * (qui ne vaut 1 qu'une fois les deux feuilles signées) ou par un score
     * saisi sans aucune fiche équipe signée.
     * @return array|null ['action','label','url'] ou null si plus rien à faire
     */
    public function getNextMatchActionForSide(array $match, string $side, bool $presentsFilled): ?array
    {
        $id = $match['id_match'];
        $signTeam = (int)($match['is_sign_team_' . $side] ?? 0) === 1;
        $scoreFilled = (int)($match['is_match_score_filled'] ?? 0) === 1;
        $signMatch = (int)($match['is_sign_match_' . $side] ?? 0) === 1;
        $surveyFilled = (int)($match['is_survey_filled_' . $side] ?? 0) === 1;
        $frozen = (int)($match['is_sign_team_dom'] ?? 0) === 1 || (int)($match['is_sign_team_ext'] ?? 0) === 1;
        $forfeit = (int)($match['is_forfait'] ?? 0) === 1 || ($scoreFilled && !$frozen);

        if (!$presentsFilled && !$forfeit) {
            return ['action' => 'fill_players', 'label' => 'Remplir les joueurs présents', 'url' => '/match.html?id_match=' . $id . '#presents'];
        }
        if (!$signTeam && !$forfeit) {
            return ['action' => 'sign_team', 'label' => 'Signer la fiche équipe', 'url' => '/match.html?id_match=' . $id . '#presents'];
        }
        if (!$scoreFilled) {
            return ['action' => 'fill_score', 'label' => 'Remplir le score', 'url' => '/match.html?id_match=' . $id . '#score'];
        }
        if (!$signMatch) {
            return ['action' => 'sign_match', 'label' => 'Signer la feuille de match', 'url' => '/match.html?id_match=' . $id . '#feuille'];
        }
        if (!$surveyFilled) {
            return ['action' => 'fill_survey', 'label' => 'Remplir le sondage', 'url' => '/match.html?id_match=' . $id . '#sondage'];
        }
        return null;
    }

    /**
     * Actions en attente du responsable connecté, pour ses matchs déjà joués
     * (date <= aujourd'hui) et NON encore certifiés par la commission.
     * Un élément par match, avec sa prochaine action.
     * Utilisé pour afficher des toasts à la connexion (issue #240).
     *
     * @return array
     * @throws Exception
     */
    public function getMyPendingMatchActions(): array
    {
        @session_start();
        $team_id = $_SESSION['id_equipe'] ?? null;
        if (empty($team_id) || !is_numeric($team_id)) {
            return [];
        }
        $team_id = (int)$team_id;
        $matches = $this->get_matches(
            "(m.id_equipe_dom = $team_id OR m.id_equipe_ext = $team_id)
                    AND m.match_status NOT IN ('ARCHIVED')
                    AND m.certif = 0
                    AND STR_TO_DATE(m.date_reception, '%d/%m/%Y') <= CURDATE()");
        if (empty($matches)) {
            return array();
        }
        // Matchs où l'équipe du responsable a déjà saisi des joueurs présents
        // (indicateur fiable par camp, contrairement à is_match_player_filled).
        $ids = array_map(static fn($m) => (int)$m['id_match'], $matches);
        $idList = implode(',', $ids);
        $filledRows = $this->sql_manager->execute(
            "SELECT DISTINCT mp.id_match
             FROM match_player mp
             JOIN joueur_equipe je ON je.id_joueur = mp.id_player
             WHERE je.id_equipe = $team_id AND mp.id_match IN ($idList)");
        $presentsByMatch = array();
        foreach ($filledRows as $row) {
            $presentsByMatch[(int)$row['id_match']] = true;
        }

        $result = array();
        foreach ($matches as $match) {
            $side = ((int)$match['id_equipe_dom'] === $team_id) ? 'dom' : 'ext';
            $presentsFilled = isset($presentsByMatch[(int)$match['id_match']]);
            $action = $this->getNextMatchActionForSide($match, $side, $presentsFilled);
            if ($action === null) {
                continue;
            }
            $result[] = array(
                'id_match' => $match['id_match'],
                'code_match' => $match['code_match'],
                'libelle_competition' => $match['libelle_competition'],
                'division' => $match['division'],
                'date_reception' => $match['date_reception'],
                'equipe_adverse' => $side === 'dom' ? $match['equipe_ext'] : $match['equipe_dom'],
                'action' => $action['action'],
                'label' => $action['label'],
                'url' => $action['url'],
            );
        }
        return $result;
    }

    /**
     * @throws Exception
     */
    public function getMyClubMatches()
    {
        @session_start();
        // Un responsable de club n'a pas d'équipe propre : on résout le club
        // directement depuis la session. Sinon, on déduit le club de l'équipe.
        if (UserManager::isClubLeader() && !empty($_SESSION['id_club'])) {
            $id_club = (int)$_SESSION['id_club'];
            return $this->get_matches(
                "(
                        m.id_equipe_dom IN (SELECT id_equipe FROM equipes WHERE id_club = $id_club)
                        OR
                        m.id_equipe_ext IN (SELECT id_equipe FROM equipes WHERE id_club = $id_club)
                        )
                        AND m.match_status NOT IN ('ARCHIVED')");
        }
        $team_id = $_SESSION['id_equipe'];
        return $this->get_matches(
            "(
                    m.id_equipe_dom IN (SELECT id_equipe
                                        FROM equipes
                                        WHERE id_club IN (
                                            SELECT id_club
                                            FROM equipes
                                            WHERE id_equipe = $team_id))
                    OR
                    m.id_equipe_ext IN (SELECT id_equipe
                                        FROM equipes
                                        WHERE id_club IN (
                                            SELECT id_club
                                            FROM equipes
                                            WHERE id_equipe = $team_id))
                    )
                    AND m.match_status NOT IN ('ARCHIVED')");
    }

    /**
     * Matchs programmés aujourd'hui (date_reception = date du jour), triés par
     * heure. Utilisé par l'encart "Matchs du jour" de la page d'accueil (#230).
     *
     * Endpoint PUBLIC : on ne renvoie qu'un sous-ensemble whitelisté des champs
     * (matchs_view contient des emails d'équipe qu'il ne faut pas exposer).
     * date_reception est stockée au format dd/mm/yyyy → STR_TO_DATE pour comparer
     * à CURDATE().
     *
     * @return array
     * @throws Exception
     */
    public function getMatchesOfTheDay(): array
    {
        $matches = $this->get_matches(
            "STR_TO_DATE(m.date_reception, '%d/%m/%Y') = CURDATE() AND m.match_status != 'ARCHIVED'",
            "heure_reception"
        );
        return array_map(static function ($m) {
            return array(
                'id_match' => $m['id_match'],
                'code_match' => $m['code_match'],
                'code_competition' => $m['code_competition'],
                'libelle_competition' => $m['libelle_competition'] ?? null,
                'division' => $m['division'],
                'equipe_dom' => $m['equipe_dom'],
                'equipe_ext' => $m['equipe_ext'],
                'date_reception' => $m['date_reception'],
                'heure_reception' => $m['heure_reception'],
                'gymnasium' => $m['gymnasium'] ?? null,
                'score_equipe_dom' => $m['score_equipe_dom'] ?? null,
                'score_equipe_ext' => $m['score_equipe_ext'] ?? null,
                'is_match_score_filled' => $m['is_match_score_filled'] ?? null,
            );
        }, $matches);
    }

    /**
     * @param $id_match
     * @return mixed
     * @throws Exception
     */
    public function get_match($id_match)
    {
        // `get_matches()` prend une clause WHERE toute faite : impossible d'y lier
        // un paramètre, donc on valide avant de composer (issue #270).
        if (!is_numeric($id_match)) {
            throw new Exception("Identifiant de match invalide !");
        }
        $id_match = (int)$id_match;
        $results = $this->get_matches("m.id_match = $id_match");
        $count_results = count($results);
        if ($count_results !== 1) {
            throw new Exception("Erreur lors de la récupération des données du match ! Trouvé $count_results match(s) !");
        }
        return $results[0];
    }

    /**
     * Équipes pour lesquelles l'utilisateur connecté peut agir sur un match :
     * celles qui lui sont rattachées (users_teams) ET l'équipe COURANTE de sa
     * session — cette dernière peut venir d'un club géré, donc sans aucune
     * ligne users_teams (cf. UserManager::switchCurrentUserTeam()).
     * @return int[]
     * @throws Exception
     */
    private function getMyAllowedTeamIds(): array
    {
        @session_start();
        $teamIds = array();
        $id_user = $_SESSION['id_user'] ?? null;
        if (!empty($id_user)) {
            $teamIds = array_map('intval', (new UserManager())->getUserTeamIds((int)$id_user));
        }
        if (!empty($_SESSION['id_equipe'])) {
            $teamIds[] = (int)$_SESSION['id_equipe'];
        }
        return array_values(array_unique($teamIds));
    }

    /**
     * @param array $match
     * @return bool
     * @throws Exception
     */
    private function isUserTeamInMatch(array $match): bool
    {
        $teamIds = $this->getMyAllowedTeamIds();
        return in_array((int)$match['id_equipe_dom'], $teamIds, true)
            || in_array((int)$match['id_equipe_ext'], $teamIds, true);
    }

    /**
     * L'équipe au nom de laquelle le compte connecté agit sur ce match, ou null
     * si aucune de ses équipes ne le joue.
     *
     * L'équipe COURANTE de la session passe d'abord : quand un compte est
     * responsable des deux équipes (derby d'un même club), c'est la seule
     * indication de celle pour laquelle il agit. Prendre l'équipe à domicile
     * d'office empêchait de signer pour l'autre (« Signature déjà effectuée »).
     * @param array $match
     * @return int|null
     * @throws Exception
     */
    private function getUserTeamIdForMatch(array $match): ?int
    {
        $teamIds = $this->getMyAllowedTeamIds();
        $mine = array_values(array_intersect(
            array((int)$match['id_equipe_dom'], (int)$match['id_equipe_ext']), $teamIds));
        $current = (int)($_SESSION['id_equipe'] ?? 0);
        return in_array($current, $mine, true) ? $current : ($mine[0] ?? null);
    }

    /**
     * Une signature engage une équipe : le serveur ne choisit pas à la place
     * d'un compte responsable des deux équipes. Même règle que les reports
     * (get_report_acting_team_id) et que `actingTeamId` dans la page du match.
     * @throws Exception 409 si aucune des deux n'est l'équipe courante
     */
    private function assert_signing_team_chosen(array $match): void
    {
        $match_teams = array((int)$match['id_equipe_dom'], (int)$match['id_equipe_ext']);
        if (count(array_intersect($match_teams, $this->getMyAllowedTeamIds())) === 2
            && !in_array((int)($_SESSION['id_equipe'] ?? 0), $match_teams, true)) {
            throw new Exception("Vous êtes responsable des deux équipes de ce match : choisissez, en haut de la page "
                . "du match, celle pour laquelle vous agissez.", 409);
        }
    }

    /**
     * @param $id_match
     * @return bool
     * @throws Exception
     */
    public function is_match_read_allowed($id_match): bool
    {
        $this->getCurrentUserDetails();
        if (UserManager::isAdmin()) {
            return true;
        }
        if (UserManager::isTeamLeader()) {
            $match = $this->get_match($id_match);
            return $this->isUserTeamInMatch($match);
        }
        return false;
    }

    /**
     * Version "API REST" de is_match_read_allowed : renvoie un tableau
     * (json-encodable + countable par le routeur rest/action.php) plutôt
     * qu'un booléen. Ne lève jamais d'exception : un utilisateur non
     * connecté ou non autorisé reçoit simplement allowed=false.
     *
     * @param $id_match
     * @return array{allowed: bool}
     */
    public function getMatchReadAccess($id_match): array
    {
        try {
            $allowed = $this->is_match_read_allowed($id_match);
        } catch (Exception $e) {
            $allowed = false;
        }
        return array('allowed' => $allowed);
    }

    /**
     * @param $id_match
     * @return bool
     * @throws Exception
     */
    public function is_match_update_allowed($id_match): bool
    {
        $this->getCurrentUserDetails();
        if (UserManager::isAdmin()) {
            return true;
        }
        if (UserManager::isTeamLeader()) {
            $match = $this->get_match($id_match);
            if (!$this->isUserTeamInMatch($match)) {
                return false;
            }
            if ($match['certif'] == 1) {
                return false;
            }
            if ($match['is_sign_match_dom'] == 1 && $match['is_sign_match_ext'] == 1) {
                return false;
            }
            return true;
        }
        return false;
    }

    /**
     * @throws Exception
     */
    public function save_match($id_match,
                               $code_match,
                               $set_1_dom,
                               $set_2_dom,
                               $set_3_dom,
                               $set_4_dom,
                               $set_5_dom,
                               $set_1_ext,
                               $set_2_ext,
                               $set_3_ext,
                               $set_4_ext,
                               $set_5_ext,
                               $referee,
                               $note,
                               $forfeit = null,
                               $version = null)
    {
        // Sans id_match, save() sautait is_match_update_allowed et faisait un
        // INSERT : tout compte connecté créait un match (issue #356).
        if (empty($id_match)) {
            throw new Exception("Match non précisé !", 400);
        }
        // page de match unique (#490) : rien n'écrase une saisie de l'autre
        // équipe, ni un score que la feuille de match signée a figé
        $this->assert_match_version($id_match, $version);
        $this->assert_score_editable($id_match);
        $sets = array(
            'set_1_dom' => $set_1_dom, 'set_2_dom' => $set_2_dom, 'set_3_dom' => $set_3_dom,
            'set_4_dom' => $set_4_dom, 'set_5_dom' => $set_5_dom,
            'set_1_ext' => $set_1_ext, 'set_2_ext' => $set_2_ext, 'set_3_ext' => $set_3_ext,
            'set_4_ext' => $set_4_ext, 'set_5_ext' => $set_5_ext,
        );
        if (!empty($forfeit)) {
            // Forfait déclaré : le score est écrit par le serveur, et aucune
            // fiche équipe n'est exigée — l'équipe absente n'en a pas (#344).
            $sets = self::forfeit_sets($forfeit);
        } elseif (self::has_score($sets)) {
            $this->assert_players_frozen($id_match);
        }
        $this->save(array_merge(array(
            'id_match' => $id_match,
            'code_match' => $code_match,
        ), $sets, array(
            'referee' => $referee,
            'note' => $note,
        )));
    }

    /**
     * Score d'un forfait : 25-0 sur trois sets pour l'équipe présente.
     * @param string $forfeit côté qui déclare forfait : 'dom' ou 'ext'
     * @throws Exception
     */
    public static function forfeit_sets($forfeit): array
    {
        if (!in_array($forfeit, array('dom', 'ext'), true)) {
            throw new Exception("Forfait invalide : préciser l'équipe forfait !", 400);
        }
        $present = $forfeit === 'dom' ? 'ext' : 'dom';
        $sets = array();
        foreach (array(1, 2, 3, 4, 5) as $s) {
            // colonnes NOT NULL : un set non joué vaut 0
            $sets["set_{$s}_$forfeit"] = 0;
            $sets["set_{$s}_$present"] = $s <= 3 ? 25 : 0;
        }
        return $sets;
    }

    /** Au moins un set saisi ? Enregistrer seulement l'arbitrage ou un commentaire reste libre. */
    private static function has_score(array $sets): bool
    {
        foreach ($sets as $value) {
            if ($value !== null && $value !== '' && (int)$value !== 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * Le score ne se saisit qu'une fois les présents figés, c'est-à-dire
     * signés par au moins une des deux équipes (issue #344, assoupli par
     * #490 : avant, il fallait les deux signatures). L'admin corrige un score
     * sans condition.
     * @throws Exception 409
     */
    public function assert_players_frozen($id_match): void
    {
        if (UserManager::isAdmin()) {
            return;
        }
        $match = $this->signature_row($id_match);
        if ((int)$match['is_sign_team_dom'] !== 1 && (int)$match['is_sign_team_ext'] !== 1) {
            throw new Exception("Le score se saisit une fois les présents signés par au moins une des deux équipes. "
                . "En cas de forfait, utiliser « Déclarer forfait ».", 409);
        }
    }

    /**
     * Le score est figé dès qu'une équipe a signé la feuille de match : elle
     * a validé le score qu'elle voyait (#490). Pour le corriger, cette équipe
     * annule d'abord sa signature. L'admin corrige sans condition.
     * @throws Exception 409
     */
    public function assert_score_editable($id_match): void
    {
        if (UserManager::isAdmin()) {
            return;
        }
        $match = $this->signature_row($id_match);
        $signed = array();
        foreach (array('dom', 'ext') as $side) {
            if ((int)$match["is_sign_match_$side"] === 1) {
                $signed[] = $match["equipe_$side"];
            }
        }
        if (!empty($signed)) {
            throw new Exception("Score figé : la feuille de match est signée par " . implode(' et ', $signed)
                . ". Pour corriger le score, il faut d'abord annuler cette signature.", 409);
        }
    }

    /**
     * Signatures et noms d'équipes, lus dans `matches` : bien plus léger que
     * `matchs_view` (~1,5 s par lecture sur les données de prod), pour les
     * contrôles faits à chaque enregistrement (#490).
     * @throws Exception
     */
    private function signature_row($id_match): array
    {
        $rows = $this->sql_manager->execute(
            "SELECT m.is_sign_team_dom + 0 AS is_sign_team_dom, m.is_sign_team_ext + 0 AS is_sign_team_ext,
                    m.is_sign_match_dom + 0 AS is_sign_match_dom, m.is_sign_match_ext + 0 AS is_sign_match_ext,
                    e1.nom_equipe AS equipe_dom, e2.nom_equipe AS equipe_ext
             FROM matches m
             JOIN equipes e1 ON e1.id_equipe = m.id_equipe_dom
             JOIN equipes e2 ON e2.id_equipe = m.id_equipe_ext
             WHERE m.id_match = ?",
            array(array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match'))));
        if (empty($rows)) {
            throw new Exception("Match introuvable !", 404);
        }
        return $rows[0];
    }

    /**
     * Empreinte de ce que les deux équipes saisissent sur la page de match :
     * présents, score, arbitrage, signatures (#490). La page l'envoie avec
     * chaque enregistrement ; si elle a changé entre-temps, l'enregistrement
     * est refusé au lieu d'écraser la saisie de l'autre équipe.
     * @throws Exception
     */
    public function match_version($id_match): string
    {
        $bindings = array(array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match')));
        $match = $this->sql_manager->execute(
            "SELECT set_1_dom, set_1_ext, set_2_dom, set_2_ext, set_3_dom, set_3_ext,
                    set_4_dom, set_4_ext, set_5_dom, set_5_ext, referee,
                    is_sign_team_dom + 0 AS std, is_sign_team_ext + 0 AS ste,
                    is_sign_match_dom + 0 AS smd, is_sign_match_ext + 0 AS sme, certif + 0 AS certif
             FROM matches WHERE id_match = ?", $bindings);
        $players = $this->sql_manager->execute(
            "SELECT id_player, id_team_reinforced FROM match_player WHERE id_match = ? ORDER BY id_player", $bindings);
        return md5(json_encode(array($match, $players)));
    }

    /**
     * Version courante du match, pour la page de match (#490).
     * @return array{version: string}
     * @throws Exception
     */
    public function get_match_version($id_match): array
    {
        if (!$this->is_match_read_allowed($id_match)) {
            throw new Exception("Vous n'êtes pas autorisé à accéder à ce match !", 403);
        }
        return array('version' => $this->match_version($id_match));
    }

    /**
     * Refuse l'enregistrement si le match a changé depuis que la page l'a
     * chargé. Sans version (anciens appels, administration), pas de contrôle.
     * @throws Exception 409
     */
    private function assert_match_version($id_match, $version): void
    {
        if ($version === null || $version === '') {
            return;
        }
        if ($version !== $this->match_version($id_match)) {
            throw new Exception("Le match a été modifié entre-temps, sans doute par l'autre équipe. "
                . "La page a été rechargée : vérifiez puis recommencez.", 409);
        }
    }

    /**
     * Enregistrement d'un match depuis l'administration.
     *
     * Tous les parametres sont optionnels : le routeur REST appelle la methode
     * avec des arguments nommes, et un formulaire n'envoie que les champs qu'il
     * declare. Un parametre obligatoire absent leverait une ArgumentCountError
     * (issue #279).
     *
     * @throws Exception
     */
    public function saveMatch(
        $code_match = null,
        $code_competition = null,
        $division = null,
        $id_equipe_dom = null,
        $id_equipe_ext = null,
        $id_gymnasium = null,
        $date_reception = null,
        $certif = null,
        $is_sign_team_dom = null,
        $is_sign_team_ext = null,
        $is_sign_match_dom = null,
        $is_sign_match_ext = null,
        $note = null,
        $parent_code_competition = null,
        $id_match = null
    )
    {
        $inputs = array(
            'code_match' => $code_match,
            'parent_code_competition' => $parent_code_competition,
            'code_competition' => $code_competition,
            'division' => $division,
            'id_equipe_dom' => $id_equipe_dom,
            'id_equipe_ext' => $id_equipe_ext,
            'id_gymnasium' => $id_gymnasium,
            'date_reception' => $date_reception,
            'certif' => $certif,
            'is_sign_team_dom' => $is_sign_team_dom,
            'is_sign_team_ext' => $is_sign_team_ext,
            'is_sign_match_dom' => $is_sign_match_dom,
            'is_sign_match_ext' => $is_sign_match_ext,
            'note' => $note,
            'id_match' => $id_match,
        );
        $this->save($inputs);
    }

    /**
     * @throws Exception
     */
    public function save($inputs): void
    {
        $bindings = array();
        if (empty($inputs['id_match'])) {
            $sql = "INSERT INTO";
        } else {
            if (!$this->is_match_update_allowed($inputs['id_match'])) {
                throw new Exception("Vous n'êtes pas autorisé à modifier ce match !");
            }
            $sql = "UPDATE";
        }
        $sql .= " matches SET ";
        foreach ($inputs as $key => $value) {
            switch ($key) {
                case 'id_match':
                case 'parent_code_competition':
                case 'equipe_dom':
                case 'equipe_ext':
                    break;
                case 'id_equipe_dom':
                case 'id_equipe_ext':
                case 'id_gymnasium':
                case 'set_1_dom':
                case 'set_1_ext':
                case 'set_2_dom':
                case 'set_2_ext':
                case 'set_3_dom':
                case 'set_3_ext':
                case 'set_4_dom':
                case 'set_4_ext':
                case 'set_5_dom':
                case 'set_5_ext':
                    if ($value === null || $value === '') {
                        $sql .= "$key = NULL,";
                        break;
                    }
                    $sql .= "$key = ?,";
                    $bindings[] = array('type' => 'i', 'value' => $value);
                    break;
                case 'date_reception':
                    $sql .= "$key = DATE(STR_TO_DATE(?, '%d/%m/%Y')),";
                    $bindings[] = array('type' => 's', 'value' => $value);
                    break;
                case 'certif':
                case 'is_sign_team_dom':
                case 'is_sign_team_ext':
                case 'is_sign_match_dom':
                case 'is_sign_match_ext':
                    $val = Generic::to_flag($value);
                    $sql .= "$key = ?,";
                    $bindings[] = array('type' => 'i', 'value' => $val);
                    break;
                default:
                    $sql .= "$key = ?,";
                    $bindings[] = array('type' => 's', 'value' => $value);
                    break;
            }
        }
        $sql = trim($sql, ',');
        $before = null;
        if (!empty($inputs['id_match'])) {
            $sql .= " WHERE id_match = ?";
            $bindings[] = array('type' => 'i', 'value' => $inputs['id_match']);
            $before = $this->match_snapshot($inputs['id_match']);
        }
        $this->sql_manager->execute($sql, $bindings);
        if (empty($inputs['id_match'])) {
            return;
        }
        $after = $this->match_snapshot($inputs['id_match']);
        // l'équipe du compte qui joue le match ; aucune pour la commission
        $this->addActivity(self::describe_match_changes($before ?? $after, $after),
            $this->getUserTeamIdForMatch($this->get_match($inputs['id_match'])));
    }

    /**
     * Champs d'un match que l'historique compare avant et après une
     * modification (journal du match, #555). Les BIT sont lus en entiers.
     * @throws Exception
     */
    private function match_snapshot($id_match): array
    {
        $rows = $this->sql_manager->execute(
            "SELECT m.code_match, m.id_equipe_dom, m.id_equipe_ext, m.id_gymnasium,
                    DATE_FORMAT(m.date_reception, '%d/%m/%Y') AS date_reception,
                    m.set_1_dom, m.set_1_ext, m.set_2_dom, m.set_2_ext, m.set_3_dom, m.set_3_ext,
                    m.set_4_dom, m.set_4_ext, m.set_5_dom, m.set_5_ext,
                    m.certif, m.referee, m.note,
                    m.is_sign_team_dom + 0 AS is_sign_team_dom, m.is_sign_team_ext + 0 AS is_sign_team_ext,
                    m.is_sign_match_dom + 0 AS is_sign_match_dom, m.is_sign_match_ext + 0 AS is_sign_match_ext
             FROM matches m
             WHERE m.id_match = ?",
            array(array('type' => 'i', 'value' => (int)$id_match)));
        return $rows[0] ?? array();
    }

    /**
     * Score lisible : « 3-1 (25-20, 22-25, 25-18, 25-21) », sets non joués
     * omis ; un set est gagné à 25 (15 au 5e) avec deux points d'écart, comme
     * dans matchs_view.
     */
    public static function score_label(array $match): string
    {
        $sets = array();
        $won = array('dom' => 0, 'ext' => 0);
        for ($s = 1; $s <= 5; $s++) {
            $dom = (int)($match["set_{$s}_dom"] ?? 0);
            $ext = (int)($match["set_{$s}_ext"] ?? 0);
            if ($dom === 0 && $ext === 0) {
                continue;
            }
            $target = $s === 5 ? 15 : 25;
            if ($dom >= $target && $dom >= $ext + 2) {
                $won['dom']++;
            } elseif ($ext >= $target && $ext >= $dom + 2) {
                $won['ext']++;
            }
            $sets[] = "$dom-$ext";
        }
        if (empty($sets)) {
            return 'aucun set';
        }
        return $won['dom'] . '-' . $won['ext'] . ' (' . implode(', ', $sets) . ')';
    }

    /**
     * Ce qu'une modification a changé, pour le journal du match (#555) :
     * « Match CODE modifié : score 3-1 (25-20, …), arbitrage … ». Le code du
     * match reste dans le texte : c'est par lui que le journal retrouve
     * l'action.
     */
    public static function describe_match_changes(array $before, array $after): string
    {
        $code_match = $after['code_match'] ?? ($before['code_match'] ?? '');
        $changed = static fn(string $key) => (string)($before[$key] ?? '') !== (string)($after[$key] ?? '');
        $changes = array();
        $sets_changed = false;
        for ($s = 1; $s <= 5; $s++) {
            $sets_changed = $sets_changed || $changed("set_{$s}_dom") || $changed("set_{$s}_ext");
        }
        if ($sets_changed) {
            $score = self::score_label($after);
            $changes[] = $score === 'aucun set' ? 'score effacé' : "score $score";
        }
        if ($changed('date_reception')) {
            $changes[] = 'date ' . ($before['date_reception'] ?? '?') . ' → ' . ($after['date_reception'] ?? '?');
        }
        if ($changed('id_equipe_dom') || $changed('id_equipe_ext')) {
            $swapped = (string)($before['id_equipe_dom'] ?? '') === (string)($after['id_equipe_ext'] ?? '')
                && (string)($before['id_equipe_ext'] ?? '') === (string)($after['id_equipe_dom'] ?? '');
            $changes[] = $swapped ? 'réception inversée' : 'équipes modifiées';
        }
        if ($changed('id_gymnasium')) {
            $changes[] = 'gymnase modifié';
        }
        if ($changed('referee')) {
            $referees = array('HOME' => 'domicile', 'AWAY' => 'extérieur', 'BOTH' => 'les deux équipes');
            $changes[] = 'arbitrage : ' . ($referees[$after['referee'] ?? ''] ?? 'non précisé');
        }
        if ($changed('note')) {
            $changes[] = trim((string)($after['note'] ?? '')) === '' ? 'commentaire effacé' : 'commentaire modifié';
        }
        if ($changed('certif')) {
            $changes[] = (int)($after['certif'] ?? 0) === 1 ? 'certifié' : 'certification retirée';
        }
        $flags = array(
            'is_sign_team_dom' => 'fiche équipes domicile', 'is_sign_team_ext' => 'fiche équipes extérieur',
            'is_sign_match_dom' => 'feuille de match domicile', 'is_sign_match_ext' => 'feuille de match extérieur',
        );
        foreach ($flags as $key => $label) {
            if ($changed($key)) {
                $changes[] = $label . ((int)($after[$key] ?? 0) === 1 ? ' signée' : ' non signée');
            }
        }
        if (empty($changes)) {
            return "Match $code_match enregistré sans changement";
        }
        return mb_substr("Match $code_match modifié : " . implode(', ', $changes), 0, 400);
    }

    /**
     * Journal du match (#555), réservé à la commission : chaque action
     * enregistrée dans `activity` qui cite le code du match, avec l'heure,
     * l'équipe et le compte (et l'admin qui agissait « en tant que »).
     *
     * @return array{code_match: string, events: array}
     * @throws Exception
     */
    public function get_match_journal($id_match): array
    {
        if (!UserManager::isAdmin()) {
            throw new Exception("Seule la commission peut consulter le journal du match !", 403);
        }
        $rows = $this->sql_manager->execute(
            "SELECT m.code_match, e_dom.nom_equipe AS equipe_dom, e_ext.nom_equipe AS equipe_ext
             FROM matches m
             LEFT JOIN equipes e_dom ON e_dom.id_equipe = m.id_equipe_dom
             LEFT JOIN equipes e_ext ON e_ext.id_equipe = m.id_equipe_ext
             WHERE m.id_match = ?",
            array(array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match'))));
        if (empty($rows)) {
            throw new Exception("Match introuvable !", 404);
        }
        $match = $rows[0];
        $code_match = (string)$match['code_match'];
        $activities = $this->sql_manager->execute(
            "SELECT a.id, a.comment, DATE_FORMAT(a.activity_date, '%Y-%m-%d') AS day,
                    DATE_FORMAT(a.activity_date, '%H:%i:%s') AS time,
                    e.nom_equipe AS team, ca.login, ca_admin.login AS acting_admin
             FROM activity a
             LEFT JOIN equipes e ON e.id_equipe = a.id_team
             LEFT JOIN comptes_acces ca ON ca.id = a.user_id
             LEFT JOIN comptes_acces ca_admin ON ca_admin.id = a.original_user_id
             WHERE a.comment LIKE ?
             ORDER BY a.activity_date, a.id",
            array(array('type' => 's', 'value' => '%' . addcslashes($code_match, '\\%_') . '%')));
        // un code peut en préfixer un autre (…_02 / …_021) : on exige qu'il
        // ne soit pas suivi d'un caractère de code
        $code = '/' . preg_quote($code_match, '/') . '(?![\w-])/u';
        $events = array();
        foreach ($activities as $activity) {
            if (!preg_match($code, (string)$activity['comment'])) {
                continue;
            }
            $events[] = array(
                'id' => (int)$activity['id'],
                'day' => $activity['day'],
                'time' => $activity['time'],
                'type' => self::journal_type((string)$activity['comment']),
                'comment' => $activity['comment'],
                'team' => $activity['team'],
                'login' => $activity['login'],
                'acting_admin' => $activity['acting_admin'],
                'source' => 'activity',
            );
        }
        $events = array_merge($events, $this->signature_events_from_emails($match, $events));
        // tri stable : à la même seconde, l'historique avant l'email
        usort($events, static fn($a, $b) => strcmp($a['day'] . $a['time'], $b['day'] . $b['time']));
        return array('code_match' => $code_match, 'events' => $events);
    }

    /**
     * Signatures d'avant leur journalisation (18/11/2026), reprises des
     * emails envoyés à chaque signature (#555). Seulement pour une fiche
     * (équipes ou feuille de match) dont l'historique n'a aucune trace.
     *
     * Le premier email nomme l'équipe qui a signé (« … signées par X ») ;
     * le second (« Fiches équipes signées », « Feuille de match signée,
     * questionnaire ») part quand l'autre équipe signe à son tour. Le compte
     * qui a signé n'est pas connu.
     * @throws Exception
     */
    private function signature_events_from_emails(array $match, array $events): array
    {
        $code_match = (string)$match['code_match'];
        $logged = array('team' => false, 'match' => false);
        foreach ($events as $event) {
            if ($event['type'] !== 'signature') {
                continue;
            }
            if (str_contains($event['comment'], 'Fiche équipes')) {
                $logged['team'] = true;
            }
            if (str_contains($event['comment'], 'Feuille de match')) {
                $logged['match'] = true;
            }
        }
        if ($logged['team'] && $logged['match']) {
            return array();
        }
        $emails = $this->sql_manager->execute(
            "SELECT id, subject, body, DATE_FORMAT(creation_date, '%Y-%m-%d') AS day,
                    DATE_FORMAT(creation_date, '%H:%i:%s') AS time
             FROM emails
             WHERE (subject LIKE '%Fiches équipes signées%' OR subject LIKE '%Feuille de match signée%')
               AND body LIKE ?
             ORDER BY creation_date, id",
            array(array('type' => 's', 'value' => '%' . addcslashes($code_match, '\\%_') . '%')));
        $code = '/' . preg_quote($code_match, '/') . '(?![\w-])/u';
        $labels = array('team' => 'Fiche équipes', 'match' => 'Feuille de match');
        $first_signer = array('team' => null, 'match' => null);
        $other = static function (?string $team) use ($match): ?string {
            if ($team === null) {
                return null;
            }
            if ($team === $match['equipe_dom']) {
                return $match['equipe_ext'];
            }
            return $team === $match['equipe_ext'] ? $match['equipe_dom'] : null;
        };
        $result = array();
        foreach ($emails as $email) {
            if (!preg_match($code, (string)$email['body'])) {
                continue;
            }
            $subject = html_entity_decode(trim((string)$email['subject']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/Fiches équipes signées par (.+)$/u', $subject, $m)) {
                [$kind, $team, $both] = array('team', trim($m[1]), false);
            } elseif (preg_match('/Fiches équipes signées$/u', $subject)) {
                [$kind, $team, $both] = array('team', null, true);
            } elseif (preg_match('/Feuille de match signée par (.+)$/u', $subject, $m)) {
                [$kind, $team, $both] = array('match', trim($m[1]), false);
            } elseif (preg_match('/Feuille de match signée, questionnaire$/u', $subject)) {
                [$kind, $team, $both] = array('match', null, true);
            } else {
                continue;
            }
            if ($logged[$kind]) {
                continue;
            }
            if ($both) {
                $team = $other($first_signer[$kind]);
                $comment = $team === null
                    ? "{$labels[$kind]} signée par les deux équipes"
                    : "{$labels[$kind]} signée pour $team (les deux équipes ont signé)";
            } else {
                $first_signer[$kind] = $team;
                $comment = "{$labels[$kind]} signée pour $team";
            }
            $result[] = array(
                'id' => 'email-' . $email['id'],
                'day' => $email['day'],
                'time' => $email['time'],
                'type' => 'signature',
                'comment' => $comment,
                'team' => $team,
                'login' => null,
                'acting_admin' => null,
                'source' => 'email',
            );
        }
        return $result;
    }

    /** Famille d'une action du journal, pour l'icône et les filtres (#555). */
    public static function journal_type(string $comment): string
    {
        return match (true) {
            str_starts_with($comment, 'Présents'), str_starts_with($comment, 'Les présents') => 'players',
            str_starts_with($comment, 'Signature annulée'), (bool)preg_match('/^(Fiche équipes|Feuille de match) signée/u', $comment) => 'signature',
            str_starts_with($comment, 'Report'), str_starts_with($comment, 'Date de report') => 'report',
            str_contains($comment, 'a vu sa date modifiée') => 'date',
            str_starts_with($comment, 'Match ') && (str_contains($comment, ' modifié') || str_contains($comment, 'sans changement')),
            str_starts_with($comment, 'Le match ') && str_contains($comment, 'a ete modifie') => 'score',
            str_contains($comment, 'sanctionné') => 'sanction',
            default => 'other',
        };
    }


    /**
     * @param $team_id
     * @param $date_string
     * @return bool
     * @throws Exception
     */
    public function has_match($team_id, $date_string): bool
    {
        // tested ok
        $sql = "SELECT * 
                FROM matches
                WHERE (id_equipe_dom = ? OR id_equipe_ext = ?) 
                  AND date_reception = STR_TO_DATE(?, '%d/%m/%Y')";
        $bindings = array(
            array('type' => 'i', 'value' => $team_id),
            array('type' => 'i', 'value' => $team_id),
            array('type' => 's', 'value' => $date_string)
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        return count($results) > 0;
    }

    /**
     * @throws Exception
     */
    public function certify_matchs(string $ids)
    {
        $ids = explode(',', $ids);
        foreach ($ids as $id) {
            $this->certify_match($id);
        }
    }

    /**
     * @throws Exception
     */
    public function flip_matchs(string $ids)
    {
        $ids = explode(',', $ids);
        foreach ($ids as $id) {
            $this->flip_match($id);
        }
    }

    /**
     * @throws Exception
     */
    public function certify_match(string $id): void
    {
        $this->is_action_allowed(__FUNCTION__, $id);
        $sql = "UPDATE matches 
                SET certif = 1
                WHERE id_match = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 'i',
            'value' => $id
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @throws Exception
     */
    public function add_match_player($id_match, $player_id, $id_team_reinforced = null)
    {
        // id_team_reinforced : l'équipe qu'un renfort renforce (issue #348), NULL sinon.
        $sql = "INSERT INTO match_player(id_match, id_player, id_team_reinforced)
                VALUE (?, ?, ?) 
                ON DUPLICATE KEY UPDATE id_match = id_match, 
                                        id_player = id_player";
        $bindings = array();
        $bindings[] = array(
            'type' => 'i',
            'value' => $id_match
        );
        $bindings[] = array(
            'type' => 'i',
            'value' => $player_id
        );
        $bindings[] = array(
            'type' => 'i',
            'value' => $id_team_reinforced === null ? null : (int)$id_team_reinforced
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @param $id_match
     * @param $id_player
     * @throws Exception
     */
    public function delete_match_player($id_match, $id_player)
    {
        $this->is_action_allowed(__FUNCTION__, $id_match);
        $sql = "DELETE FROM match_player 
            WHERE id_match = ?
            AND id_player = ?";
        // paramètres liés (issue #355)
        $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match')),
            array('type' => 'i', 'value' => Generic::parse_id($id_player, 'identifiant de joueur')),
        ));
    }

    /**
     * @throws Exception
     */
    public function getLastResults()
    {
        $sql = file_get_contents(__DIR__ . '/../sql/get_last_results.sql');
        $results = $this->sql_manager->execute($sql);
        foreach ($results as $index => $result) {
            $code_competition = $result['code_competition'];
            switch ($code_competition) {
                case 'mo':
                case 'm':
                case 'f':
                case 'kh':
                case 'c':
                case 'po':
                case 'px':
                    $division = $result['division'];
                    $results[$index]['url'] = "championship.php?d=$division&c=$code_competition";
                    break;
                case 'kf':
                case 'cf':
                    $results[$index]['url'] = "cup.php?c=$code_competition";
                    break;
                default :
                    break;
            }
        }
        return $results;
    }

    /**
     * Derniers résultats, version courte pour la page d'accueil : les seules
     * colonnes affichées, et quelques lignes. `getLastResults` renvoie toute la
     * vue des matchs des dix derniers jours (~100 Ko) pour la page complète.
     *
     * @throws Exception
     */
    public function getLastResultsSummary(): array
    {
        $sql = "SELECT m.id_match, m.code_match, m.code_competition, m.libelle_competition, m.division,
                       m.equipe_dom, m.equipe_ext, m.score_equipe_dom, m.score_equipe_ext,
                       m.date_reception, m.heure_reception
                FROM matchs_view m
                WHERE (m.score_equipe_dom != 0 OR m.score_equipe_ext != 0)
                  AND m.match_status = 'CONFIRMED'
                  AND m.date_reception IS NOT NULL
                  AND STR_TO_DATE(m.date_reception, '%d/%m/%Y') <= CURDATE()
                  AND STR_TO_DATE(m.date_reception, '%d/%m/%Y') >= DATE_ADD(CURDATE(), INTERVAL -10 DAY)
                ORDER BY STR_TO_DATE(m.date_reception, '%d/%m/%Y') DESC, m.heure_reception DESC, m.id_match DESC
                LIMIT 6";
        return $this->sql_manager->execute($sql);
    }

    /**
     * @throws Exception
     */
    public function getWeekMatches(): array|int|string|null
    {
        $sql = file_get_contents(__DIR__ . '/../sql/get_week_matchs.sql');
        $bindings = array();
        $results = $this->sql_manager->execute($sql, $bindings);
        foreach ($results as $index => $result) {
            $code_competition = $result['code_competition'];
            switch ($code_competition) {
                case 'mo':
                case 'm':
                case 'f':
                case 'kh':
                case 'c':
                case 'po':
                case 'px':
                    $division = $result['division'];
                    $results[$index]['url'] = "championship.php?d=$division&c=$code_competition";
                    break;
                case 'kf':
                case 'cf':
                    $results[$index]['url'] = "cup.php?c=$code_competition";
                    break;
                default :
                    break;
            }
        }
        return $results;
    }

    /**
     * @throws Exception
     */
    public function isTeamDomForMatch($id_team, $code_match)
    {
        // `$code_match` vient du client (workflow de report) : valeurs liées
        $sql = "SELECT * FROM matches
        WHERE id_equipe_dom = ?
        AND code_match = ?
        AND match_status = 'CONFIRMED'";
        $bindings = array(
            array('type' => 'i', 'value' => $id_team),
            array('type' => 's', 'value' => $code_match),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        return count($results) > 0;
    }

    /**
     * @throws Exception
     */
    function archiveMatch($ids)
    {
        // $ids vient de l'extérieur : liste assainie et valeurs liées (issue #268)
        $id_list = Generic::parse_id_list($ids);
        if (empty($id_list)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($id_list), '?'));
        $sql = "UPDATE matches 
            SET match_status = 'ARCHIVED'
            WHERE id_match IN($placeholders)";
        $bindings = array_map(fn($id) => array('type' => 'i', 'value' => $id), $id_list);
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @throws Exception
     */
    function confirmMatch($ids)
    {
        // $ids vient de l'extérieur : liste assainie et valeurs liées (issue #268)
        $id_list = Generic::parse_id_list($ids);
        if (empty($id_list)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($id_list), '?'));
        $sql = "UPDATE matches 
            SET match_status = 'CONFIRMED'
            WHERE id_match IN($placeholders)";
        $bindings = array_map(fn($id) => array('type' => 'i', 'value' => $id), $id_list);
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * @throws Exception
     */
    function unconfirmMatch($ids)
    {
        // $ids vient de l'extérieur : liste assainie et valeurs liées (issue #268)
        $id_list = Generic::parse_id_list($ids);
        if (empty($id_list)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($id_list), '?'));
        $sql = "UPDATE matches 
            SET match_status = 'NOT_CONFIRMED'
            WHERE id_match IN($placeholders)";
        $bindings = array_map(fn($id) => array('type' => 'i', 'value' => $id), $id_list);
        $this->sql_manager->execute($sql, $bindings);
    }


    /**
     * @throws Exception
     */
    public function getMatchPlayers($id_match = null): int|array|string|null
    {
        $sql = "SELECT  DISTINCT j.*,
                        e.nom_equipe AS equipe,
                        mp.id_team_reinforced,
                        m.date_reception,
                        m.id_match
                FROM matchs_view m
                         JOIN match_player mp on mp.id_match = m.id_match
                         JOIN players_view j on mp.id_player = j.id
                         LEFT JOIN joueur_equipe je ON je.id_joueur = j.id AND (je.id_equipe IN (m.id_equipe_dom, m.id_equipe_ext))
                         LEFT JOIN equipes e ON je.id_equipe = e.id_equipe
                WHERE m.id_match = ?
                ORDER BY equipe, sexe, nom, prenom";
        // paramètre lié (issue #355)
        $results = $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match')),
        ));
        return Players::adjust_photo_path_from_results($results);
    }

    /**
     * @throws Exception
     */
    public function getNotMatchPlayers($id_match = null): int|array|string|null
    {
        $sql = "SELECT DISTINCT j.*, e.nom_equipe AS equipe
                FROM joueur_equipe je
                         JOIN matches m ON (m.id_equipe_dom = je.id_equipe OR m.id_equipe_ext = je.id_equipe)
                         JOIN players_view j on j.id = je.id_joueur
                         JOIN equipes e ON e.id_equipe = je.id_equipe
                WHERE m.id_match = ?
                  AND je.id_equipe IN (m.id_equipe_dom, m.id_equipe_ext)
                  -- Un membre non jouant (issue #325) est rattache a l'equipe
                  -- pour la piloter, pas pour y jouer : il ne doit pas etre
                  -- proposable sur une feuille de match. C'est la garantie
                  -- fonctionnelle du flag — sans elle, on pourrait y coucher un
                  -- non-licencie.
                  AND je.est_jouant + 0 > 0
                  AND je.id_joueur NOT IN (SELECT id_player FROM match_player where id_match = ?)";
        // paramètres liés (issue #355)
        $id_match = Generic::parse_id($id_match, 'identifiant de match');
        $results = $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => $id_match),
            array('type' => 'i', 'value' => $id_match),
        ));
        return Players::adjust_photo_path_from_results($results);
    }

    /**
     * @param null $id_match
     * @param null $query
     * @return int|array|string|null
     * @throws Exception
     */
    public function getReinforcementPlayers($id_match = null, $query = null): int|array|string|null
    {
        if (empty($query)) {
            throw new Exception("Merci de rechercher un joueur en commençant à taper son nom !");
        }
        // Les deux paramètres étaient interpolés tels quels : injection SQL
        // ouverte à tout compte connecté (issue #351). `get_match` valide
        // l'identifiant ; la recherche passe par un paramètre lié, avec `%`
        // et `_` échappés pour qu'ils restent des caractères ordinaires.
        $match = $this->get_match($id_match);
        $this->getCurrentUserDetails();
        if (!UserManager::isAdmin() && !$this->isUserTeamInMatch($match)) {
            throw new Exception("Vous ne pouvez chercher un renfort que pour un match de votre équipe !");
        }
        $id_match = (int)$match['id_match'];
        $like = '%' . addcslashes($query, '\\%_') . '%';
        $sql = "SELECT DISTINCT j.*
                FROM players_view j
                WHERE j.full_name LIKE ?
                AND j.id NOT IN (SELECT id_player
                                   FROM match_player
                                   WHERE id_match = ?)
                AND j.id NOT IN (SELECT id_joueur
                                 FROM joueur_equipe
                                 WHERE id_equipe IN (?, ?))";
        $results = $this->sql_manager->execute($sql, array(
            array('type' => 's', 'value' => $like),
            array('type' => 'i', 'value' => $id_match),
            array('type' => 'i', 'value' => (int)$match['id_equipe_dom']),
            array('type' => 'i', 'value' => (int)$match['id_equipe_ext']),
        ));
        // Proposés quand même, avec le motif : l'écran explique le refus (#349).
        $blocked = $this->reinforcement_ineligibility(array_column($results, 'id'), $match);
        foreach ($results as $index => $row) {
            $results[$index]['reinforcement_blocked'] = $blocked[(int)$row['id']] ?? null;
        }
        return Players::adjust_photo_path_from_results($results);
    }

    /**
     * Renforts inéligibles en championnat (issue #349) : un joueur peut venir
     * d'un autre championnat, ou du même championnat mais d'une division
     * **strictement inférieure** (numéro plus grand). Seules comptent ses
     * appartenances jouantes (#325) : un membre non jouant n'évolue pas dans
     * l'équipe. Les coupes n'ont pas de niveau de division : pas de règle.
     *
     * @return array<int, string> id_joueur => motif, pour les seuls inéligibles
     * @throws Exception
     */
    private function reinforcement_ineligibility(array $player_ids, array $match): array
    {
        $ids = Generic::parse_id_list($player_ids);
        if (empty($ids) || !in_array($match['code_competition'], self::REINFORCEMENT_RULE_COMPETITIONS, true)
            || !is_numeric($match['division'])) {
            return array();
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $bindings = array_map(static fn($id) => array('type' => 'i', 'value' => $id), $ids);
        $bindings[] = array('type' => 's', 'value' => $match['code_competition']);
        $bindings[] = array('type' => 'i', 'value' => (int)$match['division']);
        $rows = $this->sql_manager->execute(
            "SELECT je.id_joueur, MIN(CAST(c.division AS UNSIGNED)) AS division
             FROM joueur_equipe je
             JOIN classements c ON c.id_equipe = je.id_equipe
             WHERE je.id_joueur IN ($placeholders)
               AND je.est_jouant + 0 > 0
               AND c.code_competition = ?
             GROUP BY je.id_joueur
             HAVING division <= ?",
            $bindings);
        $blocked = array();
        foreach ($rows as $row) {
            $blocked[(int)$row['id_joueur']] = "joue en division {$row['division']} du même championnat : "
                . "un renfort doit venir d'une division inférieure ou d'un autre championnat";
        }
        return $blocked;
    }

    /**
     * Joueurs de la liste qui ne sont membres d'aucune des deux équipes du
     * match : les renforts.
     * @return int[]
     * @throws Exception
     */
    private function reinforcements_among(array $player_ids, array $match): array
    {
        $ids = Generic::parse_id_list($player_ids);
        if (empty($ids)) {
            return array();
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $bindings = array_map(static fn($id) => array('type' => 'i', 'value' => $id), $ids);
        $bindings[] = array('type' => 'i', 'value' => (int)$match['id_equipe_dom']);
        $bindings[] = array('type' => 'i', 'value' => (int)$match['id_equipe_ext']);
        $members = array_map('intval', array_column($this->sql_manager->execute(
            "SELECT DISTINCT id_joueur FROM joueur_equipe WHERE id_joueur IN ($placeholders) AND id_equipe IN (?, ?)",
            $bindings), 'id_joueur'));
        return array_values(array_diff($ids, $members));
    }


    /**
     * @throws Exception
     */
    public function getTeamsEmailsFromMatch($code_match)
    {
        $sql = "SELECT
                    m.id_equipe_dom,
                    m.id_equipe_ext,
                    m.code_competition,
                    LEFT(m.division, 1) AS division
                FROM matches m
                WHERE m.code_match = ?
                AND m.match_status = 'CONFIRMED'";
        $bindings = array(
            array('type' => 's', 'value' => $code_match),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        if (count($results) != 1) {
            throw new Exception("Impossible de récupérer le match $code_match !");
        }
        $data = $results[0];
        $emailDom = $this->team->getTeamEmail($data['id_equipe_dom']);
        $emailExt = $this->team->getTeamEmail($data['id_equipe_ext']);
        // remove ctsd from mails
        return array($emailDom, $emailExt);
    }

    /**
     * @throws Exception
     */
    public function getTeamsEmailsFromMatchReport($code_match)
    {
        $sql = "SELECT
      m.id_equipe_dom,
      m.id_equipe_ext,
      m.code_competition
      FROM matches m
      WHERE m.code_match = ?
        AND m.match_status = 'CONFIRMED'";
        $bindings = array(
            array('type' => 's', 'value' => $code_match),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        if (count($results) != 1) {
            throw new Exception("Impossible de récupérer le match $code_match !");
        }
        $data = $results[0];
        $emailDom = $this->team->getTeamEmail($data['id_equipe_dom']);
        $emailExt = $this->team->getTeamEmail($data['id_equipe_ext']);
        $emailReport = 'report@ufolep13volley.org';
        return array($emailDom, $emailExt, $emailReport);
    }

    /**
     * @param $team_id
     * @param $match_code
     * @throws Exception
     */
    public function check_team_allowed_to_ask_report($team_id, $match_code)
    {
        $this_match = $this->get_match_by_code_match($match_code);
        $code_competition = $this_match['code_competition'];
        $rank = new Rank();
        $report_count = $rank->get_report_count($team_id, $code_competition);
        if (!$this->configuration->covid_mode) {
            if ($report_count > 0) {
                throw new Exception("Demande refusée. Votre équipe a déjà demandé un report pour cette compétition.");
            }
        }
    }

    /**
     * Seule écriture du workflow de report : `$code_match` vient du client,
     * il est lié, jamais concaténé.
     * @throws Exception
     */
    private function set_report_status(string $code_match, string $report_status): void
    {
        $sql = "UPDATE matches SET report_status = ? WHERE code_match = ?";
        $bindings = array(
            array('type' => 's', 'value' => $report_status),
            array('type' => 's', 'value' => $code_match),
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * L'équipe au nom de laquelle le compte connecté agit sur ce match :
     * l'équipe courante si elle joue le match, sinon celle de ses équipes
     * (users_teams) qui le joue. Un responsable de plusieurs équipes arrivant
     * sur un match par un lien n'a pas à changer d'équipe courante (#421).
     * Même règle que `actingTeamId` dans `utils/reportUtils.js`.
     *
     * @return int 0 si le compte ne joue pas ce match
     * @throws Exception 409 s'il est responsable des deux équipes (derby d'un
     *                   même club) sans que l'une soit l'équipe courante
     */
    private function get_report_acting_team_id(array $match): int
    {
        $match_teams = array((int)$match['id_equipe_dom'], (int)$match['id_equipe_ext']);
        $current = (int)($_SESSION['id_equipe'] ?? 0);
        if (UserManager::isTeamLeader() && in_array($current, $match_teams, true)) {
            return $current;
        }
        $own = empty($_SESSION['id_user'])
            ? array()
            : array_map('intval', (new UserManager())->getUserTeamIds((int)$_SESSION['id_user']));
        $mine = array_values(array_intersect($match_teams, $own));
        if (count($mine) > 1) {
            throw new Exception("Vous êtes responsable des deux équipes de ce match : sélectionnez l'équipe au nom de laquelle vous agissez.", 409);
        }
        return $mine[0] ?? 0;
    }

    /**
     * Qui peut agir dans le workflow de report, et dans quel état du match.
     * Mêmes règles que `utils/reportUtils.js` (`canAskReport`…), qui ne font
     * qu'afficher les boutons : c'est ici qu'elles s'appliquent.
     *
     * L'équipe qui agit — celle qui signe les emails et le journal — est celle
     * du compte qui joue le match (get_report_acting_team_id).
     *
     * La commission (admin qui ne joue pas le match) ne peut que refuser, et
     * seulement une demande en cours (#498) : demandée, ou acceptée tant que
     * la nouvelle date n'est pas transmise. Avant, elle refusait sans
     * condition d'état : sans demande, après le score, deux fois de suite.
     *
     * @return int|null l'équipe qui agit ; null pour la commission
     * @throws Exception
     */
    private function assert_report_action_allowed(string $action, array $match): ?int
    {
        if (!UserManager::is_connected()) {
            throw new Exception("Utilisateur non connecté !");
        }
        // les emails du workflow ne partent que pour un match confirmé
        if ($match['match_status'] !== 'CONFIRMED') {
            throw new Exception("Seuls les matchs confirmés peuvent faire l'objet d'un report !", 409);
        }
        $id_team = $this->get_report_acting_team_id($match);
        $id_dom = (int)$match['id_equipe_dom'];
        $id_ext = (int)$match['id_equipe_ext'];
        $is_commission = $id_team === 0 && $action === 'refuseReport' && UserManager::isAdmin();
        if ($id_team === 0 && !$is_commission) {
            throw new Exception("Seul le responsable d'une des deux équipes du match peut agir sur son report !", 403);
        }
        if ((int)$match['is_match_score_filled'] === 1) {
            throw new Exception("Le score de ce match est déjà saisi : il ne peut plus être reporté !", 409);
        }
        if ($is_commission) {
            $this->assert_commission_can_refuse_report($match);
            return null;
        }
        $is_dom = $id_team === $id_dom;
        $report_status = $match['report_status'];
        switch ($action) {
            case 'askForReport':
                if ($report_status !== 'NOT_ASKED') {
                    throw new Exception("Un report a déjà été demandé pour ce match !", 409);
                }
                break;
            case 'acceptReport':
            case 'refuseReport':
                // on répond à la demande de l'adversaire, pas à la sienne
                if ($report_status !== ($is_dom ? 'ASKED_BY_EXT' : 'ASKED_BY_DOM')) {
                    throw new Exception("Aucune demande de report de l'équipe adverse n'est en attente pour ce match !", 409);
                }
                break;
            case 'giveReportDate':
                // c'est l'équipe qui a accepté le report qui propose la date
                if ($report_status !== ($is_dom ? 'ACCEPTED_BY_DOM' : 'ACCEPTED_BY_EXT')) {
                    throw new Exception("Seule l'équipe qui a accepté le report peut en transmettre la date !", 409);
                }
                break;
            default:
                throw new Exception("Action de report inconnue : $action");
        }
        return $id_team;
    }

    /** Statuts d'une demande de report que la commission peut encore refuser (#498). */
    private const REPORT_STATUSES_REFUSABLE_BY_COMMISSION = array(
        'ASKED_BY_DOM', 'ASKED_BY_EXT', 'ACCEPTED_BY_DOM', 'ACCEPTED_BY_EXT');

    /**
     * La commission refuse une demande en cours : demandée, ou acceptée tant
     * que la nouvelle date n'est pas transmise. Une fois le match déplacé, le
     * refus ne le ramènerait pas à sa date : c'est une modification de date,
     * qui se fait depuis l'administration des matchs.
     * @throws Exception 409
     */
    private function assert_commission_can_refuse_report(array $match): void
    {
        if (!in_array($match['report_status'], self::REPORT_STATUSES_REFUSABLE_BY_COMMISSION, true)) {
            throw new Exception("Aucune demande de report en cours pour ce match !", 409);
        }
        if ($this->is_report_date_given($match['code_match'])) {
            throw new Exception("La nouvelle date de ce match est déjà transmise : le report a eu lieu. "
                . "Pour revenir sur la date, modifiez le match depuis l'administration.", 409);
        }
    }

    /**
     * @throws Exception
     */
    private function is_report_date_given(string $code_match): bool
    {
        foreach ($this->get_report_events($code_match) as $event) {
            if ($event['event'] === 'date') {
                return true;
            }
        }
        return false;
    }

    /**
     * Étapes du workflow de report d'un match, lues dans l'historique
     * (`activity`), dans l'ordre. Le journal ne porte pas l'identifiant du
     * match : chaque action y écrit « … pour le match CODE », qu'on retrouve
     * ici. Le motif de la demande et la date transmise n'y figurent que
     * depuis #498 ; avant, ils sont repris des emails du workflow.
     *
     * @return array<int, array{event: string, date: string, actor: string|null,
     *     id_team: int|null, reason: string|null, report_date: string|null,
     *     previous_date: string|null, login: string|null, acting_admin: string|null}>
     * @throws Exception
     */
    private function get_report_events(string $code_match): array
    {
        $like_code = addcslashes($code_match, '\\%_');
        $rows = $this->sql_manager->execute(
            "SELECT a.comment, a.activity_date, DATE_FORMAT(a.activity_date, '%d/%m/%Y %H:%i') AS date_label,
                    a.id_team, ca.login, ca_admin.login AS acting_admin
             FROM activity a
             LEFT JOIN comptes_acces ca ON ca.id = a.user_id
             LEFT JOIN comptes_acces ca_admin ON ca_admin.id = a.original_user_id
             WHERE a.comment LIKE ?
               AND (a.comment LIKE 'Report %' OR a.comment LIKE 'Date de report %')
             ORDER BY a.activity_date, a.id",
            array(array('type' => 's', 'value' => "%pour le match $like_code%")));
        $code = preg_quote($code_match, '/');
        $patterns = array(
            'ask' => "/^Report demandé par (.+?) pour le match $code(?![\\w-])(?:, raison: (.*))?$/su",
            'accept' => "/^Report accepté par (.+?) pour le match $code(?![\\w-])/su",
            'refuse_admin' => "/^Report refusé par la commission pour le match $code(?![\\w-])(?:, raison: (.*))?$/su",
            'refuse' => "/^Report refusé par (.+?) pour le match $code(?![\\w-])(?:, raison: (.*))?$/su",
            'date' => "/^Date de report transmise par (.+?) pour le match $code(?![\\w-])"
                . "(?: : nouvelle date le (\\d{2}\\/\\d{2}\\/\\d{4})(?: au lieu du (\\d{2}\\/\\d{2}\\/\\d{4}))?)?/su",
        );
        $events = array();
        foreach ($rows as $row) {
            foreach ($patterns as $event => $pattern) {
                if (!preg_match($pattern, $row['comment'], $m)) {
                    continue;
                }
                $is_date = $event === 'date';
                $reason_group = array('ask' => 2, 'refuse' => 2, 'refuse_admin' => 1)[$event] ?? null;
                $events[] = array(
                    'event' => $event,
                    'date' => $row['date_label'],
                    'activity_date' => $row['activity_date'],
                    'actor' => $event === 'refuse_admin' ? null : $m[1],
                    'id_team' => empty($row['id_team']) ? null : (int)$row['id_team'],
                    'reason' => ($reason_group !== null && ($m[$reason_group] ?? '') !== '') ? $m[$reason_group] : null,
                    'report_date' => ($is_date && !empty($m[2])) ? $m[2] : null,
                    'previous_date' => ($is_date && !empty($m[3])) ? $m[3] : null,
                    'login' => $row['login'],
                    'acting_admin' => $row['acting_admin'],
                );
                break;
            }
        }
        return $this->complete_report_events_from_emails($code_match, $events);
    }

    /**
     * Avant #498, le journal ne gardait ni le motif de la demande ni la date
     * transmise : on les reprend du corps de l'email envoyé au même moment
     * (le plus proche dans le temps, à moins d'une heure).
     * @throws Exception
     */
    private function complete_report_events_from_emails(string $code_match, array $events): array
    {
        $subjects = array(
            'ask' => '[UFOLEP13VOLLEY]Demande de report de ',
            'date' => '[UFOLEP13VOLLEY]Transmission de date de report de ',
        );
        $missing = array_filter($events, fn($e) => ($e['event'] === 'ask' && $e['reason'] === null)
            || ($e['event'] === 'date' && $e['report_date'] === null));
        if (empty($missing)) {
            return $events;
        }
        $emails = $this->sql_manager->execute(
            "SELECT subject, body, creation_date FROM emails WHERE subject LIKE ?",
            array(array('type' => 's', 'value' => '%pour le match ' . addcslashes($code_match, '\\%_'))));
        foreach ($events as $i => $event) {
            if (!isset($missing[$i])) {
                continue;
            }
            $best = null;
            $best_gap = 3600;
            foreach ($emails as $email) {
                if (!str_starts_with($email['subject'], $subjects[$event['event']])) {
                    continue;
                }
                $gap = abs(strtotime($email['creation_date']) - strtotime($event['activity_date']));
                if ($gap <= $best_gap) {
                    $best = $email;
                    $best_gap = $gap;
                }
            }
            if ($best === null) {
                continue;
            }
            if ($event['event'] === 'ask'
                && preg_match('/La raison avancée est la suivante: (.*?)\.<br>/su', $best['body'], $m)) {
                $events[$i]['reason'] = html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
            if ($event['event'] === 'date'
                && preg_match('/La nouvelle date pour le match est le: (\d{2}\/\d{2}\/\d{4})/u', $best['body'], $m)) {
                $events[$i]['report_date'] = $m[1];
            }
        }
        return $events;
    }

    /**
     * Cycle de vie de la demande de report d'un match (#498), pour la page du
     * match : statut, date initiale et actuelle, et chaque étape (qui, quand,
     * motif, date transmise). Réservé à la commission et aux responsables des
     * deux équipes ; seule la commission voit le compte qui a agi.
     * @throws Exception
     */
    public function get_report_history($id_match): array
    {
        $rows = $this->sql_manager->execute(
            "SELECT m.code_match, m.id_equipe_dom, m.id_equipe_ext, m.report_status,
                    DATE_FORMAT(m.date_reception, '%d/%m/%Y') AS date_reception,
                    DATE_FORMAT(m.date_original, '%d/%m/%Y') AS date_original
             FROM matches m
             WHERE m.id_match = ?",
            array(array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match'))));
        if (empty($rows)) {
            throw new Exception("Match introuvable !", 404);
        }
        $match = $rows[0];
        $this->getCurrentUserDetails();
        $is_admin = UserManager::isAdmin();
        // même règle que is_match_read_allowed, sans relire matchs_view (~1,5 s)
        if (!$is_admin && !(UserManager::isTeamLeader() && $this->isUserTeamInMatch($match))) {
            throw new Exception("Vous n'êtes pas autorisé à accéder à ce match !", 403);
        }
        $events = array();
        $date_given = false;
        foreach ($this->get_report_events((string)$match['code_match']) as $event) {
            $date_given = $date_given || $event['event'] === 'date';
            $side = null;
            if ($event['id_team'] === (int)$match['id_equipe_dom']) {
                $side = 'dom';
            } elseif ($event['id_team'] === (int)$match['id_equipe_ext']) {
                $side = 'ext';
            }
            unset($event['activity_date'], $event['id_team']);
            $event['side'] = $side;
            if (!$is_admin) {
                $event['login'] = null;
                $event['acting_admin'] = null;
            }
            $events[] = $event;
        }
        return array(
            'report_status' => $match['report_status'],
            'date_original' => $match['date_original'],
            'date_reception' => $match['date_reception'],
            'date_given' => $date_given,
            'events' => $events,
        );
    }

    /**
     * @param $code_match
     * @param $reason
     * @return bool
     * @throws Exception
     */
    public function askForReport($code_match, $reason)
    {
        $match = $this->get_match_by_code_match($code_match);
        $code_match = $match['code_match'];
        $sessionIdEquipe = $this->assert_report_action_allowed(__FUNCTION__, $match);
        $reason = self::require_report_reason($reason);
        $this->check_team_allowed_to_ask_report($sessionIdEquipe, $code_match);
        $report_status = $sessionIdEquipe === (int)$match['id_equipe_dom']
            ? 'ASKED_BY_DOM'
            : 'ASKED_BY_EXT';
        $this->set_report_status($code_match, $report_status);
        // le motif, pour la chronologie de la page du match (#498)
        $this->addActivity("Report demandé par " . $this->team->getTeamName($sessionIdEquipe)
            . " pour le match $code_match, raison: " . $reason, $sessionIdEquipe);
        (new Emails())->sendMailAskForReport($code_match, $reason, $sessionIdEquipe);
        return true;
    }

    /**
     * @param $code_match
     * @param $report_date
     * @throws Exception
     */
    public function giveReportDate($code_match, $report_date)
    {
        $match = $this->get_match_by_code_match($code_match);
        $code_match = $match['code_match'];
        $sessionIdEquipe = $this->assert_report_action_allowed(__FUNCTION__, $match);
        $report_datetime = DateTime::createFromFormat('d/m/Y', $report_date);
        if (!$report_datetime) {
            throw new Exception("Impossible de déterminer la date de report, merci de respecter le format jj/mm/aaaa (exemple: 03/01/2023 pour le 3 Janvier 2023) !");
        }
        $date_string = $report_date;
        if ($this->has_match($match['id_equipe_dom'], $date_string)) {
            throw new Exception("L'équipe " . $match['equipe_dom'] . " a déjà un match ce soir là !");
        }
        if ($this->has_match($match['id_equipe_ext'], $date_string)) {
            throw new Exception("L'équipe " . $match['equipe_ext'] . " a déjà un match ce soir là !");
        }
        $sql = "UPDATE matches 
                SET date_reception = DATE(STR_TO_DATE(?, '%d/%m/%Y')) 
                WHERE code_match = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 's',
            'value' => $date_string
        );
        $bindings[] = array(
            'type' => 's',
            'value' => $code_match
        );
        $this->sql_manager->execute($sql, $bindings);
        // la date, et celle qu'elle remplace, pour la chronologie (#498)
        $this->addActivity("Date de report transmise par " . $this->team->getTeamName($sessionIdEquipe)
            . " pour le match $code_match : nouvelle date le " . $report_datetime->format('d/m/Y')
            . " au lieu du " . $match['date_reception'], $sessionIdEquipe);
        (new Emails())->sendMailGiveReportDate($code_match, $report_date, $sessionIdEquipe);
    }

    /**
     * @param $code_match
     * @param $reason
     * @return bool
     * @throws Exception
     */
    public function refuseReport($code_match, $reason)
    {
        // un code inconnu échoue ici, avant toute écriture
        $match = $this->get_match_by_code_match($code_match);
        $code_match = $match['code_match'];
        // une seule voie : l'équipe du match si la session en est responsable,
        // sinon la commission — un admin également responsable ne refuse plus
        // deux fois (statut réécrit, deux emails)
        $sessionIdEquipe = $this->assert_report_action_allowed(__FUNCTION__, $match);
        $reason = self::require_report_reason($reason);
        if ($sessionIdEquipe !== null) {
            $report_status = $sessionIdEquipe === (int)$match['id_equipe_dom']
                ? 'REFUSED_BY_DOM'
                : 'REFUSED_BY_EXT';
            $this->set_report_status($code_match, $report_status);
            $this->addActivity(
                "Report refusé par " . $this->team->getTeamName($sessionIdEquipe) .
                " pour le match $code_match, raison: " . $reason, $sessionIdEquipe);
            (new Emails())->sendMailRefuseReport($code_match, $reason, $sessionIdEquipe);
        } else {
            $this->set_report_status($code_match, 'REFUSED_BY_ADMIN');
            $this->addActivity("Report refusé par la commission" .
                " pour le match $code_match, raison: " . $reason);
            // un report accepté puis refusé par la commission n'a pas eu
            // lieu : il ne compte plus à l'équipe qui l'avait demandé (#498)
            if ($match['report_status'] === 'ACCEPTED_BY_DOM') {
                $this->rank->decrementReportCount($match['code_competition'], $match['id_equipe_ext']);
            } elseif ($match['report_status'] === 'ACCEPTED_BY_EXT') {
                $this->rank->decrementReportCount($match['code_competition'], $match['id_equipe_dom']);
            }
            (new Emails())->sendMailRefuseReportAdmin($code_match, $reason);
        }
        return true;
    }

    /**
     * Le motif d'une demande ou d'un refus de report : obligatoire, il part
     * dans l'email aux deux équipes et dans la chronologie.
     * @throws Exception 400
     */
    private static function require_report_reason($reason): string
    {
        $reason = trim((string)$reason);
        if ($reason === '') {
            throw new Exception("Le motif est obligatoire.", 400);
        }
        return $reason;
    }

    /**
     * @param $code_match
     * @return bool
     * @throws Exception
     */
    public function acceptReport($code_match)
    {
        // un code inconnu échoue ici, avant toute écriture
        $this_match = $this->get_match_by_code_match($code_match);
        $code_match = $this_match['code_match'];
        // un report s'accepte au nom d'une équipe : il faut le rôle
        // responsable d'équipe (cumulable avec admin — issue #251), et la
        // demande doit venir de l'adversaire
        $sessionIdEquipe = $this->assert_report_action_allowed(__FUNCTION__, $this_match);
        $report_status = $sessionIdEquipe === (int)$this_match['id_equipe_dom']
            ? 'ACCEPTED_BY_DOM'
            : 'ACCEPTED_BY_EXT';
        $this->set_report_status($code_match, $report_status);
        if ($sessionIdEquipe === (int)$this_match['id_equipe_dom']) {
            $this->rank->incrementReportCount($this_match['code_competition'], $this_match['id_equipe_ext']);
        } else {
            $this->rank->incrementReportCount($this_match['code_competition'], $this_match['id_equipe_dom']);
        }
        $this->addActivity("Report accepté par " . $this->team->getTeamName($sessionIdEquipe) . " pour le match $code_match", $sessionIdEquipe);
        (new Emails())->sendMailAcceptReport($code_match, $sessionIdEquipe);
        return true;
    }

    /**
     * @throws Exception
     */
    public function manage_match_players($id_match, $player_ids = null, $reinforcement_player_id = null,
                                         $reinforcements = null, $version = null): void
    {
        $this->is_action_allowed(__FUNCTION__, $id_match);
        if (!isset($id_match)) {
            throw new Exception("Impossible de trouver id_match !");
        }
        if (empty($id_match)) {
            throw new Exception("id_match vide !");
        }
        // La liste est commune aux deux équipes et réécrite en entier : sans ce
        // contrôle, le dernier enregistrement effaçait la saisie de l'autre
        // responsable, faite entre-temps (#490).
        $this->assert_match_version($id_match, $version);
        // aucun présent coché : le formulaire n'envoie pas de player_ids
        $player_ids = is_array($player_ids) ? $player_ids : array();
        // Vérifié AVANT d'effacer les présents : un refus laisse la fiche intacte.
        $all_players = array_merge(
            is_array($player_ids) ? $player_ids : array(),
            empty($reinforcement_player_id) ? array() : array($reinforcement_player_id));
        $this->assert_players_have_photo($all_players);
        $match = $this->get_match($id_match);
        $this->assert_reinforcements_eligible($all_players, $match);
        $team_for = $this->normalize_reinforcements($reinforcements, $all_players, $match);
        $this->assert_reinforcement_rules($all_players, $team_for, $match);
        // liste d'avant, pour tracer qui ajoute ou retire qui (#492)
        $before = $this->presents_by_team($match);
        $this->delete_match_players($id_match);
        if (!empty($reinforcement_player_id)) {
            $player_ids[] = $reinforcement_player_id;
        }
        if (isset($player_ids)) {
            foreach ($player_ids as $index => $player_id) {
                if (empty($player_id)) {
                    unset($player_ids[$index]);
                    continue;
                }
                $this->add_match_player($id_match, $player_id, $team_for[(int)$player_id] ?? null);
            }
        }
        $this->log_players_changes($match, $before, $this->presents_by_team($match));
    }

    /**
     * Présents du match par équipe : joueurs de l'équipe, et renforts rangés
     * dans l'équipe qu'ils renforcent.
     * @return array<int, array<int, string>> id_equipe => (id_joueur => « Prénom NOM »)
     * @throws Exception
     */
    private function presents_by_team(array $match): array
    {
        $rows = $this->sql_manager->execute(
            "SELECT mp.id_player, CONCAT(j.prenom, ' ', j.nom) AS name,
                    COALESCE(mp.id_team_reinforced, je.id_equipe) AS id_team
             FROM match_player mp
             JOIN joueurs j ON j.id = mp.id_player
             LEFT JOIN joueur_equipe je ON je.id_joueur = mp.id_player AND je.id_equipe IN (?, ?)
             WHERE mp.id_match = ?
             ORDER BY j.prenom, j.nom",
            array(
                array('type' => 'i', 'value' => (int)$match['id_equipe_dom']),
                array('type' => 'i', 'value' => (int)$match['id_equipe_ext']),
                array('type' => 'i', 'value' => (int)$match['id_match']),
            ));
        $by_team = array((int)$match['id_equipe_dom'] => array(), (int)$match['id_equipe_ext'] => array());
        foreach ($rows as $row) {
            $id_team = (int)$row['id_team'];
            if (isset($by_team[$id_team])) {
                $by_team[$id_team][(int)$row['id_player']] = $row['name'];
            }
        }
        return $by_team;
    }

    /**
     * Trace, dans l'historique de chaque équipe, les joueurs ajoutés à ses
     * présents ou retirés, et par qui (#492). La liste est commune aux deux
     * équipes : quand l'adversaire (ou la commission) modifie les présents
     * d'une équipe, son responsable est prévenu par email.
     * @param array $before présents par équipe avant l'enregistrement
     * @param array $after présents par équipe après
     * @throws Exception
     */
    private function log_players_changes(array $match, array $before, array $after): void
    {
        $actor_id = $this->getUserTeamIdForMatch($match);
        $actor = $actor_id === null ? 'la commission'
            : ($actor_id === (int)$match['id_equipe_dom'] ? $match['equipe_dom'] : $match['equipe_ext']);
        $changed = false;
        foreach (array('dom', 'ext') as $side) {
            $id_team = (int)$match["id_equipe_$side"];
            $added = array_values(array_diff_key($after[$id_team], $before[$id_team]));
            $removed = array_values(array_diff_key($before[$id_team], $after[$id_team]));
            if (empty($added) && empty($removed)) {
                continue;
            }
            $changed = true;
            $parts = array();
            if (!empty($added)) {
                $parts[] = 'ajoute ' . implode(', ', $added);
            }
            if (!empty($removed)) {
                $parts[] = 'retire ' . implode(', ', $removed);
            }
            $comment = "Présents de " . $match["equipe_$side"] . " : $actor " . implode(' ; ', $parts);
            $suffix = " — match " . $match['code_match'];
            // activity.comment : 400 caractères au plus, le code du match reste lisible
            $this->addActivity(mb_strimwidth($comment, 0, 400 - mb_strlen($suffix), '…') . $suffix, $id_team);
            if ($actor_id !== $id_team) {
                (new Emails())->players_changed_by_other($match, $side, $actor, $added, $removed,
                    $actor_id === null ? null : ($side === 'dom' ? 'ext' : 'dom'));
            }
        }
        if (!$changed) {
            $this->addActivity("Présents enregistrés sans changement — match " . $match['code_match'], $actor_id);
        }
    }

    /**
     * Équipe renforcée par chaque renfort, telle qu'envoyée par la fiche
     * (`reinforcements[id_joueur] = id_equipe`) : seulement pour les renforts,
     * et seulement l'une des deux équipes du match (issue #348).
     * @return array<int, int> id_joueur => id_equipe
     * @throws Exception 400
     */
    private function normalize_reinforcements($reinforcements, array $all_players, array $match): array
    {
        $renforts = $this->reinforcements_among($all_players, $match);
        $teams = array((int)$match['id_equipe_dom'], (int)$match['id_equipe_ext']);
        $team_for = array();
        foreach ((is_array($reinforcements) ? $reinforcements : array()) as $id_player => $id_team) {
            if (!is_numeric($id_player) || !in_array((int)$id_player, $renforts, true)) {
                continue;
            }
            if (!is_numeric($id_team) || !in_array((int)$id_team, $teams, true)) {
                throw new Exception("Un renfort ne peut renforcer que l'une des deux équipes du match !", 400);
            }
            $team_for[(int)$id_player] = (int)$id_team;
        }
        return $team_for;
    }

    /**
     * Règles de renfort en championnat (issue #348) :
     * - chaque renfort renforce une équipe désignée, que l'on gère ;
     * - un seul renfort par match et par équipe ;
     * - seulement pour compléter l'équipe jusqu'à 6 (masculin) ou 4 (féminin,
     *   mixte) : l'équipe doit en compter moins, sans dépasser avec le renfort ;
     * - mixité : renfort féminin en championnat féminin ; en mixte, le renfort
     *   comble le sexe absent de l'équipe ;
     * - un même joueur n'est renfort qu'une fois par demi-saison (coupure au
     *   1er janvier).
     * L'admin corrige une fiche sans condition ; les coupes n'y sont pas soumises.
     * @throws Exception
     */
    private function assert_reinforcement_rules(array $all_players, array $team_for, array $match): void
    {
        if (UserManager::isAdmin()
            || !in_array($match['code_competition'], self::REINFORCEMENT_RULE_COMPETITIONS, true)) {
            return;
        }
        $renforts = $this->reinforcements_among($all_players, $match);
        if (empty($renforts)) {
            return;
        }
        $players = new Players();
        foreach ($renforts as $id_player) {
            if (!isset($team_for[$id_player])) {
                throw new Exception("Préciser l'équipe renforcée par " . $players->getPlayerFullName($id_player) . " !", 400);
            }
        }
        $user_manager = new UserManager();
        foreach (array_unique($team_for) as $id_team) {
            if (!$user_manager->canManageTeam($id_team)) {
                throw new Exception("Vous ne pouvez prendre un renfort que pour votre équipe !", 403);
            }
        }
        $size = $match['code_competition'] === 'm' ? 6 : 4;
        $ids = Generic::parse_id_list($all_players);
        foreach (array((int)$match['id_equipe_dom'] => $match['equipe_dom'],
                       (int)$match['id_equipe_ext'] => $match['equipe_ext']) as $id_team => $team_name) {
            $team_renforts = array_keys($team_for, $id_team, true);
            if (empty($team_renforts)) {
                continue;
            }
            if (count($team_renforts) > 1) {
                throw new Exception("$team_name : un seul renfort par match et par équipe !", 409);
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $bindings = array(array('type' => 'i', 'value' => $id_team));
            foreach ($ids as $id) {
                $bindings[] = array('type' => 'i', 'value' => $id);
            }
            $own = $this->sql_manager->execute(
                "SELECT j.id, j.sexe FROM joueur_equipe je JOIN joueurs j ON j.id = je.id_joueur
                 WHERE je.id_equipe = ? AND je.est_jouant + 0 > 0 AND je.id_joueur IN ($placeholders)",
                $bindings);
            if (count($own) >= $size) {
                throw new Exception("$team_name compte déjà " . count($own) . " joueurs : un renfort n'est possible "
                    . "que pour compléter l'équipe jusqu'à $size.", 409);
            }
            $sexes = array_column($own, 'sexe');
            $renfort_sexe = $this->sql_manager->execute("SELECT sexe FROM joueurs WHERE id = ?",
                array(array('type' => 'i', 'value' => $team_renforts[0])))[0]['sexe'] ?? null;
            $needed = null;
            if ($match['code_competition'] === 'f') {
                $needed = 'F';
            } elseif ($match['code_competition'] === 'mo' && !in_array('F', $sexes, true)) {
                $needed = 'F';
            } elseif ($match['code_competition'] === 'mo' && !in_array('M', $sexes, true)) {
                $needed = 'M';
            }
            if ($needed !== null && $renfort_sexe !== $needed) {
                throw new Exception("$team_name : le renfort doit être " . ($needed === 'F' ? 'une joueuse' : 'un joueur')
                    . " pour respecter la mixité.", 409);
            }
        }
        $this->assert_once_per_half_season($renforts, $match);
    }

    /**
     * Un même renfort ne joue qu'un match de championnat par demi-saison :
     * juillet-décembre, puis janvier-juin (issue #348). Les renforts d'avant
     * #348 comptent aussi : ils sont reconnus comme présents membres d'aucune
     * des deux équipes, sans dépendre de id_team_reinforced.
     * @throws Exception 409
     */
    private function assert_once_per_half_season(array $renforts, array $match): void
    {
        $date = $this->sql_manager->execute("SELECT date_reception FROM matches WHERE id_match = ?",
            array(array('type' => 'i', 'value' => (int)$match['id_match'])))[0]['date_reception'] ?? null;
        if (empty($date)) {
            return;
        }
        $year = (int)substr($date, 0, 4);
        $first_half = (int)substr($date, 5, 2) >= 7;
        $start = $first_half ? "$year-07-01" : "$year-01-01";
        $end = $first_half ? "$year-12-31" : "$year-06-30";
        $competitions = implode(',', array_fill(0, count(self::REINFORCEMENT_RULE_COMPETITIONS), '?'));
        foreach ($renforts as $id_player) {
            $bindings = array(
                array('type' => 'i', 'value' => $id_player),
                array('type' => 'i', 'value' => (int)$match['id_match']),
                array('type' => 's', 'value' => $start),
                array('type' => 's', 'value' => $end),
            );
            foreach (self::REINFORCEMENT_RULE_COMPETITIONS as $code) {
                $bindings[] = array('type' => 's', 'value' => $code);
            }
            $other = $this->sql_manager->execute(
                "SELECT m.code_match, DATE_FORMAT(m.date_reception, '%d/%m/%Y') AS date_match
                 FROM match_player mp
                 JOIN matches m ON m.id_match = mp.id_match
                 WHERE mp.id_player = ?
                   AND m.id_match <> ?
                   AND m.match_status <> 'ARCHIVED'
                   AND m.date_reception BETWEEN ? AND ?
                   AND m.code_competition IN ($competitions)
                   AND mp.id_player NOT IN (SELECT id_joueur FROM joueur_equipe
                                            WHERE id_equipe IN (m.id_equipe_dom, m.id_equipe_ext))
                 LIMIT 1",
                $bindings);
            if (!empty($other)) {
                throw new Exception((new Players())->getPlayerFullName($id_player)
                    . " a déjà été renfort le {$other[0]['date_match']} (match {$other[0]['code_match']}) : "
                    . "un même renfort ne joue qu'une fois par demi-saison.", 409);
            }
        }
    }

    /**
     * Refuse un renfort inéligible (issue #349). L'admin corrige sans condition.
     * @throws Exception 409 en nommant les joueurs et le motif
     */
    private function assert_reinforcements_eligible(array $player_ids, array $match): void
    {
        if (UserManager::isAdmin()) {
            return;
        }
        $blocked = $this->reinforcement_ineligibility($this->reinforcements_among($player_ids, $match), $match);
        if (empty($blocked)) {
            return;
        }
        $names = array();
        foreach ($blocked as $id_player => $reason) {
            $names[] = (new Players())->getPlayerFullName($id_player) . " ($reason)";
        }
        throw new Exception("Renfort refusé : " . implode(' ; ', $names) . ".", 409);
    }

    /**
     * Pas de photo, pas de match (issue #343) : un joueur sans photo
     * enregistrée ne peut pas être présent, renfort compris. L'admin garde
     * la main pour corriger une fiche.
     * @throws Exception 409 en nommant les joueurs concernés
     */
    private function assert_players_have_photo(array $player_ids): void
    {
        if (UserManager::isAdmin()) {
            return;
        }
        $ids = Generic::parse_id_list($player_ids);
        if (empty($ids)) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->sql_manager->execute(
            "SELECT id, full_name, path_photo FROM players_view WHERE id IN ($placeholders)",
            array_map(static fn($id) => array('type' => 'i', 'value' => $id), $ids));
        $missing = array();
        foreach ($rows as $row) {
            if (!Players::has_photo_path($row['path_photo'])) {
                $missing[] = $row['full_name'];
            }
        }
        if (!empty($missing)) {
            throw new Exception("Photo manquante : " . implode(', ', $missing)
                . ". Un joueur sans photo ne peut pas jouer : ajoutez sa photo avant de l'inscrire sur la fiche.", 409);
        }
    }

    /**
     * @throws Exception
     */
    private function is_action_allowed(string $function_name, $id_match)
    {
        $match_manager = new MatchMgr();
        $match = $match_manager->get_match($id_match);
        $userTeamId = $this->getUserTeamIdForMatch($match);
        if (!UserManager::is_connected()) {
            throw new Exception("Utilisateur non connecté !");
        }
        if (in_array($function_name, array('sign_team_sheet', 'sign_match_sheet', 'unsign_team_sheet', 'unsign_match_sheet'), true)) {
            $this->assert_signing_team_chosen($match);
        }
        switch ($function_name) {
            case 'certify_match':
                if (UserManager::isAdmin()) {
                    return;
                }
                throw new Exception("Seule la commission est autorisée à valider un match !");
            case 'manage_match_players':
            case 'add_match_player':
            case 'delete_match_player':
                // allow admin
                if (UserManager::isAdmin()) {
                    return;
                }
                // allow only playing teams
                if ($userTeamId === null) {
                    throw new Exception("Seules les équipes ayant participé au match peuvent dire qui était là !");
                }
                // allow only team leaders
                if (!UserManager::isTeamLeader()) {
                    throw new Exception("Seuls les responsables d'équipes peuvent dire qui était là !");
                }
                // allow only CONFIRMED matches
                if ($match['match_status'] !== 'CONFIRMED') {
                    throw new Exception("Il n'est pas possible de renseigner les présents pour ce match, il faut qu'il soit confirmé !");
                }
                // allow only if not yet signed by any team
                if ($match['is_sign_team_dom'] == 1 || $match['is_sign_team_ext'] == 1) {
                    throw new Exception("Déjà signé par une des équipes !");
                }
                break;
            case 'sign_team_sheet':
                // allow admin
                if (UserManager::isAdmin()) {
                    return;
                }
                // allow only playing teams
                if ($userTeamId === null) {
                    throw new Exception("Seules les équipes participant au match peuvent signer les fiches équipes !");
                }
                // allow only team leaders
                if (!UserManager::isTeamLeader()) {
                    throw new Exception("Seuls les responsables d'équipes peuvent signer les fiches équipes !");
                }
                // allow only CONFIRMED matches
                if ($match['match_status'] !== 'CONFIRMED') {
                    throw new Exception("Match non confirmé !");
                }
                // allow only match_player filled matches
                if ($match['is_match_player_filled'] !== 1) {
                    throw new Exception("Les présents des 2 équipes n'ont pas été renseignés !");
                }
                if (!empty($match['count_status'])) {
                    $count_status = $match['count_status'];
                    throw new Exception("Il y a un souci dans la saisie: $count_status !");
                }
                // allow only if not signed yet
                if (($userTeamId == $match['id_equipe_dom'] && $match['is_sign_team_dom'] == 1) ||
                    ($userTeamId == $match['id_equipe_ext'] && $match['is_sign_team_ext'] == 1)) {
                    throw new Exception("Signature déjà effectuée !");
                }
                break;
            case 'sign_match_sheet':
                // allow admin
                if (UserManager::isAdmin()) {
                    return;
                }
                // allow only playing teams
                if ($userTeamId === null) {
                    throw new Exception("Seules les équipes participant au match peuvent signer la feuille de match !");
                }
                // allow only team leaders
                if (!UserManager::isTeamLeader()) {
                    throw new Exception("Seuls les responsables d'équipes signer la feuille de match !");
                }
                // allow only CONFIRMED matches
                if ($match['match_status'] !== 'CONFIRMED') {
                    throw new Exception("Match non confirmé !");
                }
                // allow only score filled matches
                if ($match['score_equipe_dom'] == 0 && $match['score_equipe_ext'] == 0) {
                    throw new Exception("Le score n'a pas été renseigné !");
                }
                // allow only if not signed yet
                if (($userTeamId == $match['id_equipe_dom'] && $match['is_sign_match_dom'] == 1) ||
                    ($userTeamId == $match['id_equipe_ext'] && $match['is_sign_match_ext'] == 1)) {
                    throw new Exception("Signature déjà effectuée !");
                }
                break;
            // Annuler sa propre signature (#490) ; la commission annule celles
            // des deux équipes, sans condition.
            case 'unsign_team_sheet':
            case 'unsign_match_sheet':
                if (UserManager::isAdmin()) {
                    return;
                }
                if ($userTeamId === null) {
                    throw new Exception("Seules les équipes participant au match peuvent annuler leur signature !");
                }
                if (!UserManager::isTeamLeader()) {
                    throw new Exception("Seuls les responsables d'équipes peuvent annuler leur signature !");
                }
                if ((int)$match['certif'] === 1) {
                    throw new Exception("Match certifié : contactez la commission.");
                }
                $side = $userTeamId == $match['id_equipe_dom'] ? 'dom' : 'ext';
                $other = $side === 'dom' ? 'ext' : 'dom';
                if ($function_name === 'unsign_team_sheet') {
                    if ((int)$match["is_sign_team_$side"] !== 1) {
                        throw new Exception("Votre équipe n'a pas signé la fiche équipes !");
                    }
                    if ((int)$match['is_sign_match_dom'] === 1 || (int)$match['is_sign_match_ext'] === 1) {
                        throw new Exception("Annulation impossible : la feuille de match est déjà signée. "
                            . "Il faut d'abord annuler la signature de la feuille de match.");
                    }
                } else {
                    if ((int)$match["is_sign_match_$side"] !== 1) {
                        throw new Exception("Votre équipe n'a pas signé la feuille de match !");
                    }
                    if ((int)$match["is_sign_match_$other"] === 1) {
                        throw new Exception("Annulation impossible : les deux équipes ont signé la feuille de match, "
                            . "le match est clos. Contactez la commission.");
                    }
                }
                break;
            default:
                break;
        }
    }

    /**
     * @throws Exception
     */
    public function get_match_by_code_match(string $code_match)
    {
        // Contexte de chaîne quotée dans une clause WHERE composée à la main :
        // on échappe, comme le fait déjà getMatches() (issue #270).
        $code_match = $this->sql_manager->escape($code_match);
        $results = $this->get_matches("m.code_match = '$code_match'");
        $count_results = count($results);
        if ($count_results !== 1) {
            throw new Exception("Erreur pendant la réception des données du match! Trouvé $count_results match(s) !");
        }
        return $results[0];
    }

    /**
     * @throws Exception
     */
    public function sign_team_sheet($id_match, $version = null): void
    {
        $this->is_action_allowed(__FUNCTION__, $id_match);
        // on signe les présents qu'on a vus, pas une liste changée entre-temps (#490)
        $this->assert_match_version($id_match, $version);
        $match = $this->get_match($id_match);
        $userTeamId = $this->getUserTeamIdForMatch($match);
        // L'admin signe pour les deux équipes, sauf s'il joue ce match comme
        // responsable de l'une d'elles : il ne signe alors que pour la sienne
        // (issue #419), sinon il signait à la place de l'adversaire.
        if (UserManager::isAdmin() && $userTeamId === null) {
            $sql = "UPDATE matches set is_sign_team_dom = 1, is_sign_team_ext = 1 WHERE id_match = ?";
        } else {
            switch ($userTeamId) {
                case $match['id_equipe_dom']:
                    $sql = "UPDATE matches set is_sign_team_dom = 1 WHERE id_match = ?";
                    break;
                case $match['id_equipe_ext']:
                    $sql = "UPDATE matches set is_sign_team_ext = 1 WHERE id_match = ?";
                    break;
                default:
                    throw new Exception("Equipe non concernée par ce match !");
            }
        }
        $bindings = array();
        $bindings[] = array('type' => 'i', 'value' => $id_match);
        $this->sql_manager->execute($sql, $bindings);
        $this->log_signature($match, 'team', $userTeamId);
        $match = $this->get_match($id_match);
        if ($match['is_sign_team_dom'] + $match['is_sign_team_ext'] == 1) {
            (new Emails())->team_sheet_to_be_signed($match['code_match']);
        } elseif ($match['is_sign_team_dom'] + $match['is_sign_team_ext'] == 2) {
            (new Emails())->team_sheet_signed($match['code_match']);
        }
        throw new Exception("Signature prise en compte", 200);
    }

    /**
     * Inscrit la signature dans l'historique de chaque équipe signée : date,
     * compte qui signe et compte d'origine en « agir en tant que » (issue
     * #486). Sans cela, la date d'une signature ne se déduisait que des emails.
     * @param array $before le match avant la signature
     * @param string $kind 'team' (fiche équipes) ou 'match' (feuille de match)
     * @param int|null $userTeamId équipe du compte ; null : la commission signe pour les deux
     * @throws Exception
     */
    private function log_signature(array $before, string $kind, ?int $userTeamId): void
    {
        $label = $kind === 'team' ? 'Fiche équipes' : 'Feuille de match';
        foreach (array('dom', 'ext') as $side) {
            $id_team = (int)$before["id_equipe_$side"];
            if ($userTeamId !== null && $userTeamId !== $id_team) {
                continue;
            }
            if ((int)$before["is_sign_{$kind}_$side"] === 1) {
                continue;
            }
            $this->addActivity("$label signée pour " . $before["equipe_$side"]
                . ($userTeamId === null ? ' (par la commission)' : '')
                . " — match " . $before['code_match'], $id_team);
        }
    }

    /**
     * @throws Exception
     */
    public function sign_match_sheet($id_match, $version = null): void
    {
        $this->is_action_allowed(__FUNCTION__, $id_match);
        // on signe le score qu'on a vu (#490)
        $this->assert_match_version($id_match, $version);
        $match = $this->get_match($id_match);
        $userTeamId = $this->getUserTeamIdForMatch($match);
        // Même règle que sign_team_sheet (issue #419).
        if (UserManager::isAdmin() && $userTeamId === null) {
            $sql = "UPDATE matches set is_sign_match_dom = 1, is_sign_match_ext = 1 WHERE id_match = ?";
        } else {
            switch ($userTeamId) {
                case $match['id_equipe_dom']:
                    $sql = "UPDATE matches set is_sign_match_dom = 1 WHERE id_match = ?";
                    break;
                case $match['id_equipe_ext']:
                    $sql = "UPDATE matches set is_sign_match_ext = 1 WHERE id_match = ?";
                    break;
                default:
                    throw new Exception("Equipe non concernée par ce match !");
            }
        }
        $bindings = array();
        $bindings[] = array('type' => 'i', 'value' => $id_match);
        $this->sql_manager->execute($sql, $bindings);
        $this->log_signature($match, 'match', $userTeamId);
        $match = $this->get_match($id_match);
        if ($match['is_sign_match_dom'] + $match['is_sign_match_ext'] == 1) {
            (new Emails())->match_sheet_to_be_signed($match['code_match']);
        } elseif ($match['is_sign_match_dom'] + $match['is_sign_match_ext'] == 2) {
            (new Emails())->match_sheet_signed($match['code_match']);
        }
        throw new Exception("Signature prise en compte", 200);
    }

    /**
     * Annule la signature de la fiche équipes de son équipe (#490), tant que
     * la feuille de match n'est pas signée. Les présents restent figés tant
     * qu'une des deux signatures demeure : pour les corriger, les deux
     * équipes annulent. La commission annule les deux d'un coup.
     * @throws Exception 200 « Signature annulée »
     */
    public function unsign_team_sheet($id_match, $version = null): void
    {
        $this->unsign($id_match, 'team', $version);
    }

    /**
     * Annule la signature de la feuille de match de son équipe (#490), tant
     * que l'autre équipe ne l'a pas signée : le score redevient modifiable.
     * @throws Exception 200 « Signature annulée »
     */
    public function unsign_match_sheet($id_match, $version = null): void
    {
        $this->unsign($id_match, 'match', $version);
    }

    /**
     * @param string $kind 'team' (fiche équipes) ou 'match' (feuille de match)
     * @throws Exception
     */
    private function unsign($id_match, string $kind, $version): void
    {
        $this->is_action_allowed($kind === 'team' ? 'unsign_team_sheet' : 'unsign_match_sheet', $id_match);
        $this->assert_match_version($id_match, $version);
        $match = $this->get_match($id_match);
        $userTeamId = $this->getUserTeamIdForMatch($match);
        $sides = array();
        foreach (array('dom', 'ext') as $side) {
            $is_mine = $userTeamId === null ? UserManager::isAdmin() : $userTeamId === (int)$match["id_equipe_$side"];
            if ($is_mine && (int)$match["is_sign_{$kind}_$side"] === 1) {
                $sides[] = $side;
            }
        }
        if (empty($sides)) {
            throw new Exception("Aucune signature à annuler !");
        }
        $label = $kind === 'team' ? 'Fiche équipes' : 'Feuille de match';
        foreach ($sides as $side) {
            // nom de colonne choisi dans une liste fermée, jamais saisi
            $this->sql_manager->execute("UPDATE matches SET is_sign_{$kind}_$side = 0 WHERE id_match = ?",
                array(array('type' => 'i', 'value' => (int)$match['id_match'])));
            $this->addActivity("Signature annulée : $label de " . $match["equipe_$side"]
                . ($userTeamId === null ? ' (par la commission)' : '')
                . " — match " . $match['code_match'], (int)$match["id_equipe_$side"]);
        }
        (new Emails())->signature_cancelled($this->get_match($id_match), $kind, $sides, $userTeamId === null);
        throw new Exception("Signature annulée", 200);
    }

    /**
     * @throws Exception
     */
    public function flip_match($id_match)
    {
        $match = $this->get_match($id_match);

        // Créer la date à partir du format français
        $originalDate = DateTime::createFromFormat('d/m/Y', $match['date_reception']);
        if ($originalDate === false) {
            $originalDate = new DateTime($match['date_reception']);
        }
        $weekStart = (clone $originalDate)->modify('monday this week');
        $update_match = [
            'id_match' => $match['id_match'],
            'code_match' => $match['code_match'],
            'id_equipe_dom' => $match['id_equipe_ext'],
            'id_equipe_ext' => $match['id_equipe_dom'],
        ];
        require_once 'TimeSlot.php';
        $tsm = new TimeSlot();
        $timeslots = $tsm->get("c.id_equipe = " . $match['id_equipe_ext']);
        if (count($timeslots) >= 1) {
            $timeslot = $timeslots[0];
            $update_match['id_gymnasium'] = $timeslot['id_gymnase'];
            // Conversion jour français -> offset depuis lundi
            $jourToOffset = [
                'Lundi' => 0,
                'Mardi' => 1,
                'Mercredi' => 2,
                'Jeudi' => 3,
                'Vendredi' => 4,
                'Samedi' => 5,
                'Dimanche' => 6,
            ];
            $dayOffset = $jourToOffset[$timeslot['jour']] ?? 0;
            $newDate = (clone $weekStart)->modify("+{$dayOffset} days");
            $update_match['date_reception'] = $newDate->format('d/m/Y');
            $this->save($update_match);
        }
    }

    /**
     * Un sondage ne se lit ou ne s'écrit que pour un match de sa propre
     * équipe, sauf pour un admin (issue #351).
     * @return int l'identifiant de match, validé
     * @throws Exception
     */
    private function assert_survey_allowed($id_match): int
    {
        $match = $this->get_match($id_match);
        if (!UserManager::isAdmin() && !$this->isUserTeamInMatch($match)) {
            throw new Exception("Vous ne pouvez répondre au sondage que pour un match de votre équipe !");
        }
        return (int)$match['id_match'];
    }

    /**
     * Équipe au nom de laquelle le compte répond au sondage d'un match
     * (issue #482) : l'équipe courante de la session si elle joue le match
     * (choisie dans le menu, y compris par un responsable de club), sinon
     * l'équipe du compte qui le joue.
     * @throws Exception si aucune équipe du compte ne joue ce match
     */
    private function survey_team_for_match(int $id_match): int
    {
        $match = $this->get_match($id_match);
        @session_start();
        $current = (int)($_SESSION['id_equipe'] ?? 0);
        if ($current !== 0 && in_array($current, array((int)$match['id_equipe_dom'], (int)$match['id_equipe_ext']), true)) {
            return $current;
        }
        $team = $this->getUserTeamIdForMatch($match);
        if ($team === null) {
            throw new Exception("Choisissez d'abord, dans le menu, l'équipe au nom de laquelle répondre au sondage !");
        }
        return $team;
    }

    /**
     * Dernier sondage de l'équipe pour ce match, ou null (issue #482).
     * @throws Exception
     */
    private function team_survey_id(int $id_match, int $id_equipe): ?int
    {
        $rows = $this->sql_manager->execute(
            "SELECT MAX(id) AS id FROM survey WHERE id_match = ? AND id_equipe = ?",
            array(
                array('type' => 'i', 'value' => $id_match),
                array('type' => 'i', 'value' => $id_equipe),
            ));
        return empty($rows[0]['id']) ? null : (int)$rows[0]['id'];
    }

    /**
     * @throws Exception
     */
    public function get_survey($id_match = null)
    {
        // Endpoint longtemps public : sans id_match, il livrait à n'importe
        // qui tous les sondages, commentaires et logins compris (issue #351).
        $userDetails = $this->getCurrentUserDetails();
        if (empty($id_match)) {
            // liste complète : écran admin des sondages
            if (!UserManager::isAdmin()) {
                throw new Exception("Seul un admin peut consulter l'ensemble des sondages !");
            }
            return $this->survey->get();
        }
        $id_match = $this->assert_survey_allowed($id_match);
        $id_user = (int)$userDetails['id_user'];
        // le sondage de l'équipe, quel que soit le compte qui l'a rempli
        // (responsable d'équipe ou de club, issue #482)
        $results = $this->survey->get("s.id_match = ? AND s.id_equipe = ?", array(
            array('type' => 'i', 'value' => $id_match),
            array('type' => 'i', 'value' => $this->survey_team_for_match($id_match)),
        ));
        $count_results = count($results);
        // Pas encore de sondage, ou un sondage de l'ancienne échelle 0..10 :
        // on repart d'un formulaire neuf, tout à `=` (issue #350).
        if ($count_results === 0 || (int)$results[0]['scale_version'] !== Survey::SCALE_VERSION) {
            return array(
                'id' => null,
                'user_id' => $id_user,
                'id_match' => $id_match,
                'on_time' => 0,
                'spirit' => 0,
                'referee' => 0,
                'catering' => 0,
                'global' => 0,
                'comment' => null,
                'scale_version' => Survey::SCALE_VERSION,
            );
        }
        if ($count_results > 1) {
            throw new Exception("Erreur lors de la récupération des données du sondage ! Trouvé $count_results sondage(s) !");
        }
        return $results[0];
    }

    /**
     * @throws Exception
     */
    public function save_survey($id_match,
                                $on_time,
                                $spirit,
                                $referee,
                                $catering,
                                $global,
                                $comment = null,
                                $id = null): int|array|string|null
    {
        // Échelle -- - = + ++ stockée en -2..+2 (issue #350).
        $ratings = ['on_time' => $on_time, 'spirit' => $spirit, 'referee' => $referee, 'catering' => $catering, 'global' => $global];
        foreach ($ratings as $field => $value) {
            if (filter_var($value, FILTER_VALIDATE_INT) === false
                || (int)$value < Survey::MIN_RATING || (int)$value > Survey::MAX_RATING) {
                throw new InvalidArgumentException("La note '$field' doit être comprise entre "
                    . Survey::MIN_RATING . " et " . Survey::MAX_RATING . " (reçu: $value)");
            }
            $ratings[$field] = (int)$value;
        }
        // une note -- doit être expliquée, pour que la commission sache quoi traiter
        if (in_array(Survey::MIN_RATING, $ratings, true) && trim((string)$comment) === '') {
            throw new InvalidArgumentException("Une note à -- doit être expliquée en commentaire !");
        }
        $userDetails = $this->getCurrentUserDetails();
        $id_user = $userDetails['id_user'];
        $id_match = $this->assert_survey_allowed($id_match);
        // Le sondage est celui d'une ÉQUIPE (issue #482) : l'équipe courante
        // si elle joue le match, sinon celle du compte.
        $id_equipe = $this->survey_team_for_match($id_match);
        // Sans ce contrôle, un `id` quelconque réécrivait le sondage d'un autre
        // compte, en se l'attribuant au passage (issue #351) : seul celui de
        // l'équipe, pour ce match, se modifie.
        if (!empty($id)) {
            $own = $this->sql_manager->execute(
                "SELECT id FROM survey WHERE id = ? AND id_equipe = ? AND id_match = ?",
                array(
                    array('type' => 'i', 'value' => (int)$id),
                    array('type' => 'i', 'value' => $id_equipe),
                    array('type' => 'i', 'value' => $id_match),
                ));
            if (count($own) !== 1) {
                throw new Exception("Ce sondage ne vous appartient pas !");
            }
        }
        // Un sondage par équipe et par match : un nouvel envoi met à jour le
        // précédent. Le compte du club en avait laissé 15 sur un même match.
        $id = $this->team_survey_id($id_match, $id_equipe);
        $inputs = array(
            'id' => $id,
            'user_id' => $id_user,
            'id_match' => $id_match,
            'id_equipe' => $id_equipe,
            'on_time' => $ratings['on_time'],
            'spirit' => $ratings['spirit'],
            'referee' => $ratings['referee'],
            'catering' => $ratings['catering'],
            'global' => $ratings['global'],
            'comment' => $comment,
            'scale_version' => Survey::SCALE_VERSION,
        );
        $inserted = $this->survey->save($inputs);
        // l'identifiant du sondage, créé ou mis à jour
        return $id ?? (int)$inserted;
    }

    /**
     * @throws Exception
     */
    public function delete_match_players($id_match): void
    {
        $sql = "DELETE FROM match_player 
            WHERE id_match = ?";
        $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => Generic::parse_id($id_match, 'identifiant de match')),
        ));

    }

    /**
     * Get available dates for a match with availability checking.
     * Uses batch SQL queries to avoid N+1 performance issues.
     * @param int $id_match
     * @param bool $check_opposite_gymnasium
     * @param bool $force_date
     * @return array
     * @throws Exception
     */
    public function get_available_dates_for_match(int $id_match, bool $check_opposite_gymnasium = false, bool $force_date = false): array
    {
        $match = $this->get_match($id_match);
        $competition = $this->get_competition_details($match['code_competition']);

        $start_date = $this->parse_date_dmY($competition['start_date_formatted']);
        $end_date = $this->get_competition_end_date($competition);
        $today = new DateTime('today');

        // Skip past dates: start from today if competition already started
        if ($start_date < $today) {
            $start_date = clone $today;
        }

        // Determine receiving team and gymnasium
        $receiving_team_id = $match['id_equipe_dom'];
        $gymnasium_id = $match['id_gymnasium'];
        if ($check_opposite_gymnasium) {
            $receiving_team_id = $match['id_equipe_ext'];
            $opposite_gymnasium = $this->get_team_gymnasium($receiving_team_id);
            if ($opposite_gymnasium) {
                $gymnasium_id = $opposite_gymnasium;
            }
        }

        // Get the receiving team's reception day(s) from créneau
        $reception_days = $this->get_team_reception_days($receiving_team_id);

        // Batch: fetch all team matches in the period (excluding current match)
        $team_busy_dates = $this->get_team_busy_dates(
            $match['id_equipe_dom'],
            $match['id_equipe_ext'],
            $start_date->format('d/m/Y'),
            $end_date->format('d/m/Y'),
            $id_match
        );

        // Batch: fetch gymnasium usage per date in the period (excluding current match)
        $gymnasium_usage = $this->get_gymnasium_usage_in_period(
            $gymnasium_id,
            $start_date->format('d/m/Y'),
            $end_date->format('d/m/Y'),
            $id_match
        );

        // Batch: fetch all blacklisted dates in the period
        $blacklisted_dates = $this->get_blacklisted_dates_in_period(
            $start_date->format('d/m/Y'),
            $end_date->format('d/m/Y')
        );

        // Batch: fetch all matches for week conflict detection (excluding current match)
        $all_team_matches = $this->get_team_matches_in_period(
            $match['id_equipe_dom'],
            $match['id_equipe_ext'],
            $start_date->format('d/m/Y'),
            $end_date->format('d/m/Y'),
            $id_match
        );

        // Batch: fetch public holidays and school holidays Zone B
        $start_year = (int)$start_date->format('Y');
        $end_year = (int)$end_date->format('Y');
        $public_holidays = $this->get_french_public_holidays($start_year);
        if ($end_year !== $start_year) {
            $public_holidays = array_merge($public_holidays, $this->get_french_public_holidays($end_year));
        }
        $school_holidays = $this->get_school_holidays_zone_b($start_date, $end_date);

        $available_dates = array();
        $current_date = clone $start_date;
        while ($current_date <= $end_date) {
            $date_str = $current_date->format('d/m/Y');
            $date_ymd = $current_date->format('Y-m-d');

            // Skip dates that don't match the receiving team's créneau day
            $day_name = $this->get_french_day_name($current_date);
            $matches_reception_day = empty($reception_days) || in_array($day_name, $reception_days);

            if (!$matches_reception_day && !$force_date) {
                $current_date->modify('+1 day');
                continue;
            }

            // Skip holidays and school vacations (unless force_date)
            $is_holiday = $this->is_holiday_or_vacation($date_ymd, $public_holidays, $school_holidays);

            if ($is_holiday && !$force_date) {
                $current_date->modify('+1 day');
                continue;
            }

            if ($force_date) {
                $available_dates[] = array(
                    'date' => $date_str,
                    'available' => true,
                    'gymnasium_available' => true,
                    'teams_available' => true,
                    'matches_reception_day' => $matches_reception_day,
                    'is_holiday' => $is_holiday,
                    'week_conflicts' => array('home_team_conflicts' => array(), 'away_team_conflicts' => array())
                );
                $current_date->modify('+1 day');
                continue;
            }

            $home_busy = in_array($date_ymd, $team_busy_dates['home']);
            $away_busy = in_array($date_ymd, $team_busy_dates['away']);
            $teams_available = !$home_busy && !$away_busy;

            $gym_count = $gymnasium_usage['dates'][$date_ymd] ?? 0;
            $gymnasium_available = $gym_count < $gymnasium_usage['capacity'];

            $is_blacklisted = in_array($date_ymd, $blacklisted_dates);

            $week_conflicts = $this->compute_week_conflicts_from_matches(
                $all_team_matches,
                $match['id_equipe_dom'],
                $match['id_equipe_ext'],
                $current_date
            );

            $available_dates[] = array(
                'date' => $date_str,
                'available' => $teams_available && $gymnasium_available && !$is_blacklisted,
                'gymnasium_available' => $gymnasium_available,
                'teams_available' => $teams_available,
                'matches_reception_day' => true,
                'is_holiday' => false,
                'week_conflicts' => $week_conflicts
            );
            $current_date->modify('+1 day');
        }

        return $available_dates;
    }

    /**
     * @param string $date format d/m/Y
     * @param string $code_competition
     * @return bool
     * @throws Exception
     */
    public function is_date_within_competition_period(string $date, string $code_competition): bool
    {
        $competition = $this->get_competition_details($code_competition);
        $check_date = DateTime::createFromFormat('d/m/Y', $date);
        $start_date = $this->parse_date_dmY($competition['start_date_formatted']);
        $end_date = $this->get_competition_end_date($competition);

        return $check_date >= $start_date && $check_date <= $end_date;
    }

    /**
     * Check teams availability for a specific date.
     * Single SQL query for both teams, excludes the match being moved.
     * @param int $home_team_id
     * @param int $away_team_id
     * @param string $date format d/m/Y
     * @param int|null $exclude_match_id match being moved (to exclude from busy check)
     * @return array
     * @throws Exception
     */
    public function check_teams_availability_for_date(int $home_team_id, int $away_team_id, string $date, ?int $exclude_match_id = null): array
    {
        $sql = "SELECT id_equipe_dom, id_equipe_ext FROM matches 
                WHERE date_reception = STR_TO_DATE(?, '%d/%m/%Y')
                AND (id_equipe_dom IN (?, ?) OR id_equipe_ext IN (?, ?))
                AND match_status NOT IN ('ARCHIVED')";
        $bindings = array(
            array('type' => 's', 'value' => $date),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
        );
        if ($exclude_match_id) {
            $sql .= " AND id_match != ?";
            $bindings[] = array('type' => 'i', 'value' => $exclude_match_id);
        }

        $results = $this->sql_manager->execute($sql, $bindings);
        $home_busy = false;
        $away_busy = false;
        foreach ($results as $row) {
            if ($row['id_equipe_dom'] == $home_team_id || $row['id_equipe_ext'] == $home_team_id) {
                $home_busy = true;
            }
            if ($row['id_equipe_dom'] == $away_team_id || $row['id_equipe_ext'] == $away_team_id) {
                $away_busy = true;
            }
        }

        return array(
            'home_team_available' => !$home_busy,
            'away_team_available' => !$away_busy
        );
    }

    /**
     * Check if gymnasium is available for a specific date.
     * Excludes the match being moved.
     * @param int $gymnasium_id
     * @param string $date format d/m/Y
     * @param int|null $exclude_match_id
     * @return bool
     * @throws Exception
     */
    public function is_gymnasium_available_for_date(int $gymnasium_id, string $date, ?int $exclude_match_id = null): bool
    {
        $sql = "SELECT g.nb_terrain, COUNT(m.id_match) as scheduled_matches 
                FROM gymnase g 
                LEFT JOIN matches m ON g.id = m.id_gymnasium 
                    AND m.date_reception = STR_TO_DATE(?, '%d/%m/%Y')
                    AND m.match_status NOT IN ('ARCHIVED')";
        $bindings = array(
            array('type' => 's', 'value' => $date),
        );
        if ($exclude_match_id) {
            $sql .= " AND m.id_match != ?";
            $bindings[] = array('type' => 'i', 'value' => $exclude_match_id);
        }
        $sql .= " WHERE g.id = ? GROUP BY g.id, g.nb_terrain";
        $bindings[] = array('type' => 'i', 'value' => $gymnasium_id);

        $result = $this->sql_manager->execute($sql, $bindings);
        if (empty($result)) {
            return true;
        }
        return $result[0]['scheduled_matches'] < $result[0]['nb_terrain'];
    }

    /**
     * Get week conflicts for teams (matches already scheduled the same week).
     * Excludes the match being moved.
     * @param int $home_team_id
     * @param int $away_team_id
     * @param string $date format d/m/Y
     * @param int|null $exclude_match_id
     * @return array
     * @throws Exception
     */
    public function get_week_conflicts_for_teams(int $home_team_id, int $away_team_id, string $date, ?int $exclude_match_id = null): array
    {
        $check_date = DateTime::createFromFormat('d/m/Y', $date);
        $week_start = clone $check_date;
        $week_start->modify('monday this week');
        $week_end = clone $week_start;
        $week_end->modify('sunday this week');

        $sql = "SELECT m.id_match, m.id_equipe_dom, m.id_equipe_ext, 
                       DATE_FORMAT(m.date_reception, '%d/%m/%Y') as match_date,
                       e1.nom_equipe as nom_dom, e2.nom_equipe as nom_ext
                FROM matches m
                JOIN equipes e1 ON m.id_equipe_dom = e1.id_equipe
                JOIN equipes e2 ON m.id_equipe_ext = e2.id_equipe
                WHERE m.date_reception BETWEEN STR_TO_DATE(?, '%d/%m/%Y') AND STR_TO_DATE(?, '%d/%m/%Y')
                AND m.match_status NOT IN ('ARCHIVED')
                AND (m.id_equipe_dom IN (?, ?) OR m.id_equipe_ext IN (?, ?))";
        $bindings = array(
            array('type' => 's', 'value' => $week_start->format('d/m/Y')),
            array('type' => 's', 'value' => $week_end->format('d/m/Y')),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
        );
        if ($exclude_match_id) {
            $sql .= " AND m.id_match != ?";
            $bindings[] = array('type' => 'i', 'value' => $exclude_match_id);
        }

        $matches = $this->sql_manager->execute($sql, $bindings);
        return $this->build_week_conflicts($matches, $home_team_id, $away_team_id);
    }

    /**
     * @param int $id_match
     * @param string $new_date format d/m/Y
     * @param int $gymnasium_id
     * @param bool $invert_reception
     * @param string|null $comment
     * @throws Exception
     */
    public function modify_match_date(int $id_match, string $new_date, int $gymnasium_id = 0, bool $invert_reception = false, ?string $comment = null): void
    {
        if (!$this->is_match_date_modification_allowed($id_match)) {
            throw new Exception("Vous n'êtes pas autorisé à modifier la date de ce match !");
        }

        $match = $this->get_match($id_match);
        $old_date = $match['date_reception'];

        if ($invert_reception) {
            $opposite_gym = $this->get_team_gymnasium($match['id_equipe_ext']);
            if ($opposite_gym) {
                $gymnasium_id = $opposite_gym;
            }
        }
        if ($gymnasium_id <= 0) {
            $gymnasium_id = $match['id_gymnasium'];
        }

        $bindings = array();
        $sql = "UPDATE matches SET date_reception = STR_TO_DATE(?, '%d/%m/%Y'), id_gymnasium = ?";
        $bindings[] = array('type' => 's', 'value' => $new_date);
        $bindings[] = array('type' => 'i', 'value' => $gymnasium_id);

        if ($invert_reception) {
            $sql .= ", id_equipe_dom = ?, id_equipe_ext = ?";
            $bindings[] = array('type' => 'i', 'value' => $match['id_equipe_ext']);
            $bindings[] = array('type' => 'i', 'value' => $match['id_equipe_dom']);
        }

        if ($comment) {
            $sql .= ", note = ?";
            $bindings[] = array('type' => 's', 'value' => trim(($match['note'] ?? '') . "\n" . $comment));
        }

        $sql .= " WHERE id_match = ?";
        $bindings[] = array('type' => 'i', 'value' => $id_match);

        $this->sql_manager->execute($sql, $bindings);
        $this->addActivity("Le match {$match['code_match']} a vu sa date modifiée pour le $new_date", $this->getUserTeamIdForMatch($match));

        // Re-fetch updated match for email (teams may have been inverted)
        $updated_match = $this->get_match($id_match);
        $this->send_date_change_notification($updated_match, $old_date, $new_date, $invert_reception, $comment);
    }

    /**
     * @param int $id_match
     * @return bool
     * @throws Exception
     */
    public function is_match_date_modification_allowed(int $id_match): bool
    {
        $match = $this->get_match($id_match);

        if ($match['match_status'] !== 'NOT_CONFIRMED') {
            return false;
        }

        $this->getCurrentUserDetails();
        if (UserManager::isAdmin()) {
            return true;
        }
        if (UserManager::isTeamLeader()) {
            return $this->isUserTeamInMatch($match);
        }
        return false;
    }

    /**
     * @param string $code_competition
     * @return array
     * @throws Exception
     */
    private function get_competition_details(string $code_competition): array
    {
        $sql = "SELECT c.*, DATE_FORMAT(c.start_date, '%d/%m/%Y') AS start_date_formatted, d.date_limite AS limit_date 
                FROM competitions c 
                LEFT JOIN dates_limite d ON d.code_competition = c.code_competition 
                WHERE c.code_competition = ?";
        $bindings = array(array('type' => 's', 'value' => $code_competition));
        $results = $this->sql_manager->execute($sql, $bindings);

        if (empty($results)) {
            throw new Exception("Compétition non trouvée : $code_competition");
        }
        return $results[0];
    }

    /**
     * @param array $competition
     * @return DateTime
     */
    private function get_competition_end_date(array $competition): DateTime
    {
        if (!empty($competition['limit_date'])) {
            $end = DateTime::createFromFormat('d/m/Y', $competition['limit_date']);
            if ($end) {
                return $end;
            }
        }
        return $this->parse_date_dmY($competition['start_date_formatted'])->modify('+1 year');
    }

    /**
     * @param int $team_id
     * @return array List of French day names (e.g. ['Lundi', 'Mercredi'])
     * @throws Exception
     */
    private function get_team_reception_days(int $team_id): array
    {
        $sql = "SELECT DISTINCT c.jour FROM creneau c WHERE c.id_equipe = ? ORDER BY c.usage_priority";
        $bindings = array(array('type' => 'i', 'value' => $team_id));
        $results = $this->sql_manager->execute($sql, $bindings);
        return array_column($results, 'jour');
    }

    /**
     * @param DateTime $date
     * @return string French day name
     */
    private function get_french_day_name(DateTime $date): string
    {
        $days = array(1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche');
        return $days[(int)$date->format('N')];
    }

    /**
     * @param string $date_string format d/m/Y
     * @return DateTime
     * @throws Exception
     */
    private function parse_date_dmY(string $date_string): DateTime
    {
        $date = DateTime::createFromFormat('d/m/Y', $date_string);
        if (!$date) {
            throw new Exception("Format de date invalide : $date_string (attendu d/m/Y)");
        }
        $date->setTime(0, 0, 0);
        return $date;
    }

    /**
     * Get French public holidays for a given year.
     * @param int $year
     * @return array of Y-m-d strings
     */
    private function get_french_public_holidays(int $year): array
    {
        $url = "https://calendrier.api.gouv.fr/jours-feries/metropole/$year.json";
        $context = stream_context_create(array('http' => array('timeout' => 5)));
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            error_log("Failed to fetch public holidays from API for year $year");
            return array();
        }
        $data = json_decode($response, true);
        if (empty($data)) {
            return array();
        }
        return array_keys($data);
    }

    /**
     * Get Zone B school holidays from the French government API.
     * Returns an array of [start_date, end_date] periods in Y-m-d format.
     * @param DateTime $start_date
     * @param DateTime $end_date
     * @return array of ['start' => 'Y-m-d', 'end' => 'Y-m-d']
     */
    private function get_school_holidays_zone_b(DateTime $start_date, DateTime $end_date): array
    {
        $start_month = (int)$start_date->format('m');
        $start_year = (int)$start_date->format('Y');
        if ($start_month >= 8) {
            $annee_scolaire = $start_year . '-' . ($start_year + 1);
        } else {
            $annee_scolaire = ($start_year - 1) . '-' . $start_year;
        }

        $url = 'https://data.education.gouv.fr/api/explore/v2.1/catalog/datasets/fr-en-calendrier-scolaire/records'
            . '?where=' . urlencode("zones=\"Zone B\" AND annee_scolaire=\"$annee_scolaire\"")
            . '&limit=100';

        $context = stream_context_create(array('http' => array('timeout' => 5)));
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            error_log("Failed to fetch school holidays from API for $annee_scolaire");
            return array();
        }

        $data = json_decode($response, true);
        if (empty($data['results'])) {
            return array();
        }

        $periods = array();
        $seen = array();
        foreach ($data['results'] as $record) {
            $desc = $record['description'] ?? '';
            if ($desc === "Vacances d'Été") {
                continue;
            }
            $s = substr($record['start_date'] ?? '', 0, 10);
            $e = substr($record['end_date'] ?? '', 0, 10);
            $key = "$s|$e";
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $periods[] = array('start' => $s, 'end' => $e, 'description' => $desc);
        }
        return $periods;
    }

    /**
     * Check if a date falls on a French public holiday or during Zone B school holidays.
     * @param string $date_ymd Y-m-d format
     * @param array $public_holidays array of Y-m-d strings
     * @param array $school_holiday_periods array of ['start' => 'Y-m-d', 'end' => 'Y-m-d']
     * @return bool
     */
    private function is_holiday_or_vacation(string $date_ymd, array $public_holidays, array $school_holiday_periods): bool
    {
        if (in_array($date_ymd, $public_holidays)) {
            return true;
        }
        foreach ($school_holiday_periods as $period) {
            if ($date_ymd >= $period['start'] && $date_ymd <= $period['end']) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param int $team_id
     * @return int|null
     * @throws Exception
     */
    private function get_team_gymnasium(int $team_id): ?int
    {
        $sql = "SELECT c.id_gymnase FROM creneau c WHERE c.id_equipe = ? ORDER BY c.usage_priority LIMIT 1";
        $bindings = array(array('type' => 'i', 'value' => $team_id));
        $results = $this->sql_manager->execute($sql, $bindings);
        return empty($results) ? null : (int)$results[0]['id_gymnase'];
    }

    /**
     * Batch: get dates where each team is busy in the period (excluding a match).
     * @param int $home_team_id
     * @param int $away_team_id
     * @param string $start format d/m/Y
     * @param string $end format d/m/Y
     * @param int $exclude_match_id
     * @return array{home: string[], away: string[]} dates in Y-m-d format
     * @throws Exception
     */
    private function get_team_busy_dates(int $home_team_id, int $away_team_id, string $start, string $end, int $exclude_match_id): array
    {
        $sql = "SELECT DISTINCT DATE_FORMAT(m.date_reception, '%Y-%m-%d') as d, m.id_equipe_dom, m.id_equipe_ext
                FROM matches m
                WHERE m.date_reception BETWEEN STR_TO_DATE(?, '%d/%m/%Y') AND STR_TO_DATE(?, '%d/%m/%Y')
                AND m.match_status NOT IN ('ARCHIVED')
                AND m.id_match != ?
                AND (m.id_equipe_dom IN (?, ?) OR m.id_equipe_ext IN (?, ?))";
        $bindings = array(
            array('type' => 's', 'value' => $start),
            array('type' => 's', 'value' => $end),
            array('type' => 'i', 'value' => $exclude_match_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
        );
        $results = $this->sql_manager->execute($sql, $bindings);

        $home_dates = array();
        $away_dates = array();
        foreach ($results as $row) {
            if ($row['id_equipe_dom'] == $home_team_id || $row['id_equipe_ext'] == $home_team_id) {
                $home_dates[] = $row['d'];
            }
            if ($row['id_equipe_dom'] == $away_team_id || $row['id_equipe_ext'] == $away_team_id) {
                $away_dates[] = $row['d'];
            }
        }
        return array('home' => array_unique($home_dates), 'away' => array_unique($away_dates));
    }

    /**
     * Batch: get gymnasium usage count per date in the period (excluding a match).
     * @param int $gymnasium_id
     * @param string $start format d/m/Y
     * @param string $end format d/m/Y
     * @param int $exclude_match_id
     * @return array{capacity: int, dates: array<string, int>} dates keyed by Y-m-d
     * @throws Exception
     */
    private function get_gymnasium_usage_in_period(int $gymnasium_id, string $start, string $end, int $exclude_match_id): array
    {
        $sql = "SELECT g.nb_terrain,
                       DATE_FORMAT(m.date_reception, '%Y-%m-%d') as d,
                       COUNT(m.id_match) as cnt
                FROM gymnase g
                LEFT JOIN matches m ON g.id = m.id_gymnasium
                    AND m.date_reception BETWEEN STR_TO_DATE(?, '%d/%m/%Y') AND STR_TO_DATE(?, '%d/%m/%Y')
                    AND m.match_status NOT IN ('ARCHIVED')
                    AND m.id_match != ?
                WHERE g.id = ?
                GROUP BY g.nb_terrain, d";
        $bindings = array(
            array('type' => 's', 'value' => $start),
            array('type' => 's', 'value' => $end),
            array('type' => 'i', 'value' => $exclude_match_id),
            array('type' => 'i', 'value' => $gymnasium_id),
        );
        $results = $this->sql_manager->execute($sql, $bindings);

        $capacity = 999;
        $dates = array();
        foreach ($results as $row) {
            $capacity = (int)$row['nb_terrain'];
            if ($row['d'] !== null) {
                $dates[$row['d']] = (int)$row['cnt'];
            }
        }
        return array('capacity' => $capacity, 'dates' => $dates);
    }

    /**
     * Batch: get all blacklisted dates (global) in the period.
     * @param string $start format d/m/Y
     * @param string $end format d/m/Y
     * @return string[] dates in Y-m-d format
     * @throws Exception
     */
    private function get_blacklisted_dates_in_period(string $start, string $end): array
    {
        $sql = "SELECT DATE_FORMAT(closed_date, '%Y-%m-%d') as d 
                FROM blacklist_date 
                WHERE closed_date BETWEEN STR_TO_DATE(?, '%d/%m/%Y') AND STR_TO_DATE(?, '%d/%m/%Y')";
        $bindings = array(
            array('type' => 's', 'value' => $start),
            array('type' => 's', 'value' => $end),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        return array_column($results, 'd');
    }

    /**
     * Batch: get all matches involving the two teams in the period (excluding a match).
     * @param int $home_team_id
     * @param int $away_team_id
     * @param string $start format d/m/Y
     * @param string $end format d/m/Y
     * @param int $exclude_match_id
     * @return array
     * @throws Exception
     */
    private function get_team_matches_in_period(int $home_team_id, int $away_team_id, string $start, string $end, int $exclude_match_id): array
    {
        $sql = "SELECT m.id_match, m.id_equipe_dom, m.id_equipe_ext,
                       DATE_FORMAT(m.date_reception, '%Y-%m-%d') as match_date_ymd,
                       DATE_FORMAT(m.date_reception, '%d/%m/%Y') as match_date,
                       e1.nom_equipe as nom_dom, e2.nom_equipe as nom_ext
                FROM matches m
                JOIN equipes e1 ON m.id_equipe_dom = e1.id_equipe
                JOIN equipes e2 ON m.id_equipe_ext = e2.id_equipe
                WHERE m.date_reception BETWEEN STR_TO_DATE(?, '%d/%m/%Y') AND STR_TO_DATE(?, '%d/%m/%Y')
                AND m.match_status NOT IN ('ARCHIVED')
                AND m.id_match != ?
                AND (m.id_equipe_dom IN (?, ?) OR m.id_equipe_ext IN (?, ?))";
        $bindings = array(
            array('type' => 's', 'value' => $start),
            array('type' => 's', 'value' => $end),
            array('type' => 'i', 'value' => $exclude_match_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
            array('type' => 'i', 'value' => $home_team_id),
            array('type' => 'i', 'value' => $away_team_id),
        );
        return $this->sql_manager->execute($sql, $bindings);
    }

    /**
     * Compute week conflicts from pre-fetched matches (no additional SQL).
     * @param array $all_matches
     * @param int $home_team_id
     * @param int $away_team_id
     * @param DateTime $check_date
     * @return array
     */
    private function compute_week_conflicts_from_matches(array $all_matches, int $home_team_id, int $away_team_id, DateTime $check_date): array
    {
        $week_start = (clone $check_date)->modify('monday this week');
        $week_end = (clone $week_start)->modify('sunday this week');

        $home_conflicts = array();
        $away_conflicts = array();

        foreach ($all_matches as $m) {
            $match_dt = new DateTime($m['match_date_ymd']);
            if ($match_dt < $week_start || $match_dt > $week_end) {
                continue;
            }
            if ($m['id_equipe_dom'] == $home_team_id || $m['id_equipe_ext'] == $home_team_id) {
                $home_conflicts[] = array(
                    'team_name' => $m['id_equipe_dom'] == $home_team_id ? $m['nom_dom'] : $m['nom_ext'],
                    'match_date' => $m['match_date'],
                    'opponent' => $m['id_equipe_dom'] == $home_team_id ? $m['nom_ext'] : $m['nom_dom']
                );
            }
            if ($m['id_equipe_dom'] == $away_team_id || $m['id_equipe_ext'] == $away_team_id) {
                $away_conflicts[] = array(
                    'team_name' => $m['id_equipe_dom'] == $away_team_id ? $m['nom_dom'] : $m['nom_ext'],
                    'match_date' => $m['match_date'],
                    'opponent' => $m['id_equipe_dom'] == $away_team_id ? $m['nom_ext'] : $m['nom_dom']
                );
            }
        }

        return array('home_team_conflicts' => $home_conflicts, 'away_team_conflicts' => $away_conflicts);
    }

    /**
     * Build week conflicts array from query results.
     * @param array $matches
     * @param int $home_team_id
     * @param int $away_team_id
     * @return array
     */
    private function build_week_conflicts(array $matches, int $home_team_id, int $away_team_id): array
    {
        $home_conflicts = array();
        $away_conflicts = array();

        foreach ($matches as $m) {
            if ($m['id_equipe_dom'] == $home_team_id || $m['id_equipe_ext'] == $home_team_id) {
                $home_conflicts[] = array(
                    'team_name' => $m['id_equipe_dom'] == $home_team_id ? $m['nom_dom'] : $m['nom_ext'],
                    'match_date' => $m['match_date'],
                    'opponent' => $m['id_equipe_dom'] == $home_team_id ? $m['nom_ext'] : $m['nom_dom']
                );
            }
            if ($m['id_equipe_dom'] == $away_team_id || $m['id_equipe_ext'] == $away_team_id) {
                $away_conflicts[] = array(
                    'team_name' => $m['id_equipe_dom'] == $away_team_id ? $m['nom_dom'] : $m['nom_ext'],
                    'match_date' => $m['match_date'],
                    'opponent' => $m['id_equipe_dom'] == $away_team_id ? $m['nom_ext'] : $m['nom_dom']
                );
            }
        }

        return array('home_team_conflicts' => $home_conflicts, 'away_team_conflicts' => $away_conflicts);
    }

    /**
     * Send email notification for date change using the Emails system.
     * @param array $match updated match data
     * @param string $old_date
     * @param string $new_date
     * @param bool $invert_reception
     * @param string|null $comment
     * @throws Exception
     */
    private function send_date_change_notification(array $match, string $old_date, string $new_date, bool $invert_reception, ?string $comment): void
    {
        try {
            $email_dom = $this->team->getTeamEmail($match['id_equipe_dom']);
        } catch (Exception $e) {
            $email_dom = '';
        }
        try {
            $email_ext = $this->team->getTeamEmail($match['id_equipe_ext']);
        } catch (Exception $e) {
            $email_ext = '';
        }
        if (empty($email_dom) && empty($email_ext)) {
            return;
        }

        $emails = new Emails();
        // changement de date : les deux equipes doivent le savoir tout de suite,
        // pas au prochain passage du cron horaire (issue #305)
        $emails->send_email_now($emails->insert_generic_email(
            __DIR__ . '/../templates/emails/sendMailDateModification.fr.html',
            array(
                'code_match' => $match['code_match'],
                'equipe_dom' => $match['equipe_dom'] ?? '',
                'equipe_ext' => $match['equipe_ext'] ?? '',
                'old_date' => $old_date,
                'new_date' => $new_date,
                'gymnasium' => $match['gymnasium'] ?? '',
                'inversion' => $invert_reception ? "<strong>Attention : La réception a été inversée !</strong><br>" : '',
                'commentaire' => $comment ? "Commentaire : $comment<br>" : '',
            ),
            $email_dom,
            $email_ext
        ));
    }
}
