<?php

/**
 * Created by PhpStorm.
 * User: ballemand
 * Date: 17/02/2017
 * Time: 10:33
 */
require_once __DIR__ . '/Generic.php';
require_once __DIR__ . '/Photo.php';
require_once __DIR__ . '/UserManager.php';
require_once __DIR__ . '/Club.php';

class Team extends Generic
{
    private Photo $photo;

    public function __construct()
    {
        parent::__construct();
        $this->photo = new Photo();
        $this->table_name = 'equipes';
        $this->id_name = 'id_equipe';
    }

    public function getSql($query = "1=1"): string
    {
        return "SELECT
        e.code_competition, 
        comp.libelle AS libelle_competition, 
        e.nom_equipe, 
        CONCAT(e.nom_equipe, ' (', c.nom, ') - ', GROUP_CONCAT(DISTINCT CONCAT(comp.libelle, IFNULL(CONCAT('(', cl.division, ')'), '')) ORDER BY comp.libelle)) AS team_full_name,
        e.id_club,
        c.nom AS club,
        e.id_equipe,
        CONCAT(jresp.prenom, ' ', jresp.nom) AS responsable,
        TO_BASE64(CONCAT(jresp.prenom, ' ', jresp.nom)) AS responsable_base64,
        jresp.telephone AS telephone_1,
        TO_BASE64(jresp.telephone) AS telephone_1_base64,
        jsupp.telephone AS telephone_2,
        TO_BASE64(jsupp.telephone) AS telephone_2_base64,
        jresp.email,
        TO_BASE64(jresp.email) AS email_base64,
        GROUP_CONCAT(DISTINCT CONCAT(CONCAT(g.ville, ' - ', g.nom, ' - ', g.adresse, ' - ', g.gps), ' (',cr.jour, ' à ', cr.heure,')', IF(cr.has_time_constraint > 0, ' (CONTRAINTE HORAIRE FORTE)', ''), IFNULL(CONCAT(' [', g.remarques, ']'), '')) SEPARATOR ', ') AS gymnasiums_list,
        e.web_site,
        e.id_photo,
        p.path_photo,
        e.is_cup_registered,
        IF(cl.id IS NULL, 0, 1) AS is_active_team,
        GROUP_CONCAT(DISTINCT CONCAT(comp.libelle, ' division ', cl.division)) AS divisions
        FROM equipes e 
        LEFT JOIN classements cl ON cl.id_equipe = e.id_equipe
        LEFT JOIN photos p ON p.id = e.id_photo
        JOIN clubs c ON c.id=e.id_club
        JOIN competitions comp ON comp.code_competition=IFNULL(cl.code_competition, e.code_competition)
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueur_equipe jesupp ON jesupp.id_equipe=e.id_equipe AND jesupp.is_vice_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN joueurs jsupp ON jsupp.id=jesupp.id_joueur
        LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
        LEFT JOIN gymnase g ON g.id=cr.id_gymnase
        WHERE $query
        GROUP BY e.id_equipe, e.nom_equipe
        ORDER BY nom_equipe";
    }

    /**
     * @param null $query
     * @return array
     * @throws Exception
     */
    public function getTeams($query = "1=1"): array
    {
        $sql = $this->getSql($query);
        return $this->sql_manager->execute($sql);
    }

    /**
     * @param $id
     * @return array
     * @throws Exception
     */
    public function get_by_id($id): array
    {
        $query = "e.$this->id_name = ?";
        $bindings = array();
        $bindings[] = array(
            'type' => 'i',
            'value' => $id
        );
        $sql = $this->getSql($query);
        $results = $this->sql_manager->execute($sql, $bindings);
        if (empty($results)) {
            throw new Exception("Pas de donnée dispo pour l'id $id !");
        }
        return $results[0];
    }

    /**
     * @param $id
     * @return mixed
     * @throws Exception
     */
    public function getTeam($id): mixed
    {
        // `getTeams()` prend une clause WHERE toute faite : on valide avant de
        // composer. Endpoint public (issue #354).
        if (!is_numeric($id)) {
            throw new Exception("Identifiant d'équipe invalide !");
        }
        $id = (int)$id;
        $results = $this->getTeams("e.id_equipe = $id");
        if (count($results) < 1) {
            throw new Exception("Erreur pendant la récupération des données de l'équipe !");
        }
        return $results[0];
    }

    /**
     * @param $id_team
     * @return string
     * @throws Exception
     */
    public function getTeamSheet($id_team)
    {
        if ($id_team === NULL) {
            throw new Exception("Id d'équipe est vide !");
        }
        if (!$this->isTeamSheetAllowedForUser($id_team)) {
            throw new Exception("Vous n'avez pas la permission de télécharger cette fiche équipe !");
        }
        $sql = "SELECT 
        c.nom AS club,
        e.code_competition, 
        comp.libelle AS championnat,
        cla.division,
        CONCAT(jresp.prenom, ' ', jresp.nom) AS leader,
        jresp.telephone AS portable,
        jresp.email AS courriel,
        GROUP_CONCAT(CONCAT(LEFT(cr.jour, 2), ' ', cr.heure, ' ', g.nom) SEPARATOR '\n') AS gymnasiums_list,
        e.nom_equipe AS equipe,
        DATE_FORMAT(NOW(), '%d/%m/%Y') AS date_visa_ctsd
        FROM equipes e
        JOIN clubs c ON c.id=e.id_club
        LEFT JOIN classements cla ON cla.code_competition=e.code_competition AND cla.id_equipe=e.id_equipe
        JOIN competitions comp ON comp.code_competition=IFNULL(cla.code_competition, e.code_competition)
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
        LEFT JOIN gymnase g ON g.id=cr.id_gymnase
        WHERE e.id_equipe = ?
        GROUP BY equipe";
        $bindings = array(
            array('type' => 'i', 'value' => $id_team),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        if (count($results) === 0) {
            throw new Exception("Fiche équipe non trouvée !");
        }
        return $results[0];
    }

    /**
     * @throws Exception
     */
    public function rename_registered_teams()
    {
        if (!UserManager::isAdmin()) {
            throw new Exception("Seul un admin peut faire cette action !");
        }
        $sql = "UPDATE equipes e
                JOIN register r on e.id_equipe = r.old_team_id
                SET e.nom_equipe = r.new_team_name";
        $this->sql_manager->execute($sql);
    }

    /**
     * @throws Exception
     */
    public function create_team($code_competition, $team_name, $id_club)
    {
        $sql = "INSERT INTO equipes 
                SET code_competition = ?,
                    nom_equipe = ?,
                    id_club = ?";
        $bindings = array(
            array('type' => 's', 'value' => $code_competition),
            array('type' => 's', 'value' => $team_name),
            array('type' => 'i', 'value' => $id_club),
        );
        return $this->sql_manager->execute($sql, $bindings);
    }

    public function getQuickDetails($idEquipe)
    {
        $sql = "SELECT 
            e.code_competition, 
            comp.libelle AS libelle_competition, 
            e.nom_equipe, 
            CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')) AS team_full_name,
            e.id_club,
            c.nom AS club,
            e.id_equipe,
            CONCAT(jresp.prenom, ' ', jresp.nom) AS responsable,
            jresp.telephone AS telephone_1,
            jsupp.telephone AS telephone_2,
            jresp.email,
            GROUP_CONCAT(DISTINCT CONCAT(CONCAT(g.ville, ' - ', g.nom, ' - ', g.adresse, ' - ', g.gps), ' (',cr.jour, ' à ', cr.heure,')', IF(cr.has_time_constraint > 0, ' (CONTRAINTE HORAIRE FORTE)', ''), IFNULL(CONCAT(' [', g.remarques, ']'), '')) SEPARATOR '\n') AS gymnasiums_list,
            e.web_site,
            p.path_photo
        FROM equipes e 
        LEFT JOIN classements cl ON cl.id_equipe = e.id_equipe
        LEFT JOIN photos p ON p.id = e.id_photo
        JOIN clubs c ON c.id=e.id_club
        JOIN competitions comp ON comp.code_competition=IFNULL(cl.code_competition, e.code_competition)
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueur_equipe jesupp ON jesupp.id_equipe=e.id_equipe AND jesupp.is_vice_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN joueurs jsupp ON jsupp.id=jesupp.id_joueur
        LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
        LEFT JOIN gymnase g ON g.id=cr.id_gymnase
        WHERE e.id_equipe=$idEquipe        
        GROUP BY e.code_competition, 
                 comp.libelle,
                 e.nom_equipe,
                 CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')), 
                 e.id_club, 
                 c.nom, 
                 e.id_equipe, 
                 CONCAT(jresp.prenom, ' ', jresp.nom), 
                 jresp.telephone, 
                 jsupp.telephone, 
                 jresp.email, 
                 e.web_site, 
                 p.path_photo 
        ORDER BY comp.libelle, 
                 c.nom, 
                 nom_equipe";
        $results = $this->sql_manager->execute($sql);
        return $results[0];
    }

    public function getRankTeams()
    {
        $sql = "SELECT 
        cl.code_competition, 
        cl.division,
        comp.libelle AS libelle_competition,
        e.nom_equipe, 
        CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')) AS team_full_name,
        e.id_club,
        c.nom AS club,
        e.id_equipe,
        CONCAT(jresp.prenom, ' ', jresp.nom) AS responsable,
        jresp.telephone AS telephone_1,
        jsupp.telephone AS telephone_2,
        jresp.email,
        GROUP_CONCAT(DISTINCT CONCAT(CONCAT(g.ville, ' - ', g.nom, ' - ', g.adresse, ' - ', g.gps), ' (',cr.jour, ' à ', cr.heure,')', IF(cr.has_time_constraint > 0, ' (CONTRAINTE HORAIRE FORTE)', ''), IFNULL(CONCAT(' [', g.remarques, ']'), '')) SEPARATOR ', ') AS gymnasiums_list,
        e.web_site,
        p.path_photo
        FROM equipes e 
        LEFT JOIN classements cl ON cl.id_equipe = e.id_equipe
        LEFT JOIN photos p ON p.id = e.id_photo
        JOIN clubs c ON c.id=e.id_club
        JOIN competitions comp ON comp.code_competition=IFNULL(cl.code_competition, e.code_competition)
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueur_equipe jesupp ON jesupp.id_equipe=e.id_equipe AND jesupp.is_vice_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN joueurs jsupp ON jsupp.id=jesupp.id_joueur
        LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
        LEFT JOIN gymnase g ON g.id=cr.id_gymnase
        GROUP BY cl.code_competition, 
                 cl.division, 
                 comp.libelle, 
                 e.nom_equipe, 
                 CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')), 
                 e.id_club, 
                 c.nom, 
                 e.id_equipe, 
                 CONCAT(jresp.prenom, ' ', jresp.nom), 
                 jresp.telephone, 
                 jsupp.telephone, 
                 jresp.email, 
                 e.web_site, 
                 p.path_photo
        ORDER BY comp.libelle, c.nom, nom_equipe";
        return $this->sql_manager->execute($sql);
    }
    public function getActiveTeams()
    {
        $sql = "SELECT 
        cl.code_competition, 
        cl.division,
        comp.libelle AS libelle_competition,
        e.nom_equipe, 
        CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')) AS team_full_name,
        e.id_club,
        c.nom AS club,
        e.id_equipe,
        CONCAT(jresp.prenom, ' ', jresp.nom) AS responsable,
        jresp.telephone AS telephone_1,
        jsupp.telephone AS telephone_2,
        jresp.email,
        GROUP_CONCAT(DISTINCT CONCAT(CONCAT(g.ville, ' - ', g.nom, ' - ', g.adresse, ' - ', g.gps), ' (',cr.jour, ' à ', cr.heure,')', IF(cr.has_time_constraint > 0, ' (CONTRAINTE HORAIRE FORTE)', ''), IFNULL(CONCAT(' [', g.remarques, ']'), '')) SEPARATOR ', ') AS gymnasiums_list,
        e.web_site,
        p.path_photo
        FROM equipes e 
        JOIN classements cl ON cl.id_equipe = e.id_equipe
        LEFT JOIN photos p ON p.id = e.id_photo
        JOIN clubs c ON c.id=e.id_club
        JOIN competitions comp ON comp.code_competition=IFNULL(cl.code_competition, e.code_competition)
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueur_equipe jesupp ON jesupp.id_equipe=e.id_equipe AND jesupp.is_vice_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN joueurs jsupp ON jsupp.id=jesupp.id_joueur
        LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
        LEFT JOIN gymnase g ON g.id=cr.id_gymnase
        GROUP BY cl.code_competition, 
                 cl.division, 
                 comp.libelle, 
                 e.nom_equipe, 
                 CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')), 
                 e.id_club, 
                 c.nom, 
                 e.id_equipe, 
                 CONCAT(jresp.prenom, ' ', jresp.nom), 
                 jresp.telephone, 
                 jsupp.telephone, 
                 jresp.email, 
                 e.web_site, 
                 p.path_photo
        ORDER BY comp.libelle, cl.division, c.nom, nom_equipe";
        return $this->sql_manager->execute($sql);
    }

    public function getWebSites()
    {
        $sql = "SELECT DISTINCT c.nom AS nom_club, e.web_site 
        FROM equipes e
        JOIN clubs c ON c.id = e.id_club
        WHERE web_site != ''
        ORDER BY c.nom ";
        return $this->sql_manager->execute($sql);
    }

    /**
     * @throws Exception
     */
    public function saveTeam(
        $web_site = null,
        $id_club = null,
        $id_equipe = null,
        $is_cup_registered = null,
        $code_competition = null,
        $nom_equipe = null,
        $my_team = null)
    {
        $bindings = array();
        $inputs = array();
        if (!is_null($web_site)) {
            $inputs['web_site'] = $web_site;
        }
        if (!is_null($id_club)) {
            $inputs['id_club'] = $id_club;
        }
        if (!is_null($id_equipe)) {
            $inputs['id_equipe'] = $id_equipe;
        }
        if (!is_null($is_cup_registered)) {
            $inputs['is_cup_registered'] = $is_cup_registered;
        }
        if (!is_null($code_competition)) {
            $inputs['code_competition'] = $code_competition;
        }
        if (!is_null($nom_equipe)) {
            $inputs['nom_equipe'] = $nom_equipe;
        }
        // L'équipe visée est dite par l'écran, pas déduite du rôle (#424) :
        // le formulaire de l'espace responsable envoie `my_team`, l'écran
        // Équipes de l'admin envoie `id_equipe` (ou rien, pour une création).
        // Avant, l'équipe courante remplaçait toujours celle envoyée dès que
        // le compte était responsable d'équipe : un admin qui l'était aussi
        // renommait et changeait de club SA propre équipe en éditant une autre.
        @session_start();
        $from_my_team_space = Generic::to_flag($my_team) === 1
            // repli d'un client antérieur, qui n'envoyait rien
            || (!UserManager::isAdmin() && empty($inputs['id_equipe']));
        if ($from_my_team_space) {
            if (!UserManager::isTeamLeader() || empty($_SESSION['id_equipe'])) {
                throw new Exception("Aucune équipe n'est sélectionnée !", 403);
            }
            $inputs['id_equipe'] = $_SESSION['id_equipe'];
        }
        // Hors admin : pas de création d'équipe, et seulement une équipe gérée —
        // un responsable de club modifiait n'importe quelle équipe (issue #356).
        if (!UserManager::isAdmin()) {
            if (empty($inputs['id_equipe'])) {
                throw new Exception("La création d'une équipe est réservée à l'administration !", 403);
            }
            // Le choix de la coupe Isoardi a sa période (issue #467) : hors
            // admin, il passe par setMyCupRegistration, qui la vérifie.
            if (array_key_exists('is_cup_registered', $inputs)) {
                throw new Exception("La participation à la coupe Isoardi se change depuis la page de l'équipe, pendant la période prévue.", 403);
            }
            (new UserManager())->assertCanManageTeam($inputs['id_equipe']);
        }
        $before = $this->row_before($inputs['id_equipe'] ?? null, 'equipes', 'id_equipe');
        if (empty($inputs['id_equipe'])) {
            $sql = "INSERT INTO";
        } else {
            $sql = "UPDATE";
        }
        $sql .= " equipes SET ";
        foreach ($inputs as $key => $value) {
            switch ($key) {
                case 'id_equipe':
                    break;
                case 'id_club':
                    $bindings[] = array(
                        'type' => 'i',
                        'value' => $value
                    );
                    $sql .= "$key = ?,";
                    break;
                case 'is_cup_registered':
                    $val = Generic::to_flag($value);
                    $bindings[] = array('type' => 'i', 'value' => $val);
                    $sql .= "$key = ?,";
                    break;
                default:
                    $bindings[] = array(
                        'type' => 's',
                        'value' => $value
                    );
                    $sql .= "$key = ?,";
                    break;
            }
        }
        $sql = trim($sql, ',');
        if (!empty($inputs['id_equipe'])) {
            $bindings[] = array(
                'type' => 'i',
                'value' => $inputs['id_equipe']
            );
            $sql .= " WHERE id_equipe = ?";
        }
        $result = $this->sql_manager->execute($sql, $bindings);
        $id_saved = empty($inputs['id_equipe']) ? (int)$result : (int)$inputs['id_equipe'];
        // le renommage de #424 n'avait laissé aucune trace
        $written = $inputs;
        if (array_key_exists('is_cup_registered', $written)) {
            $written['is_cup_registered'] = Generic::to_flag($written['is_cup_registered']);
        }
        $activity = $this->build_activity(
            "Équipe " . ($before['nom_equipe'] ?? $inputs['nom_equipe'] ?? $id_saved), $before, $written);
        if ($activity !== null) {
            $this->addActivity($activity, $id_saved);
        }
        if (!empty($inputs['id_equipe'])) {
            $this->saveTeamPhoto($inputs['id_equipe']);
        }
    }

    /**
     * @param $idTeam
     * @throws Exception
     */
    function saveTeamPhoto($idTeam)
    {
        $team = $this->getTeam($idTeam);
        if (empty($_FILES['photo']['name'])) {
            return;
        }
        $uploaddir = 'teams_pics/';
        $uploadfile = "$uploaddir$idTeam.jpg";
        $idPhoto = $this->photo->insertPhoto($uploadfile);
        $this->linkTeamToPhoto($idTeam, $idPhoto);
        if (move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/../' . $uploadfile)) {
            $this->addActivity("Une nouvelle photo a ete transmise pour l'équipe " . $team['team_full_name'], $idTeam);
        }
    }

    /**
     * @param $idTeam
     * @param $idPhoto
     * @throws Exception
     */
    public function linkTeamToPhoto($idTeam, $idPhoto)
    {
        // issue #270
        $sql = "UPDATE equipes e SET e.id_photo = ? WHERE id_equipe = ?";
        $bindings = array(
            array('type' => 'i', 'value' => $idPhoto),
            array('type' => 'i', 'value' => $idTeam),
        );
        $this->sql_manager->execute($sql, $bindings);
    }

    public function getIdClubFromIdTeam($idTeam)
    {
        $sql = "SELECT 
        e.id_club
        FROM equipes e 
        WHERE e.id_equipe = ?";
        // valeur du client via player/addPlayersToTeam : liee (issue #355)
        $results = $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => Generic::parse_id($idTeam, "identifiant d'équipe")),
        ));
        return $results[0]['id_club'] ?? null;
    }

    /**
     * Compétitions dont l'effectif se verrouille au premier match (issue #32).
     *
     * La Coupe Khoury Hanna est la seule à faire l'objet d'inscriptions
     * d'équipe qui lui sont propres : 62 équipes portent `code_competition =
     * 'kh'`, là où les autres coupes réutilisent les équipes de championnat.
     * L'effectif inscrit en KH est donc une entité en soi, qu'on peut geler.
     *
     * Les matchs de phase finale sont en 'kf' mais réutilisent les mêmes
     * `id_equipe` : les deux codes comptent pour le verrou.
     */
    private const CUP_LOCKED_TEAM_COMPETITION = 'kh';
    private const CUP_LOCKED_MATCH_COMPETITIONS = ['kh', 'kf'];

    /**
     * L'effectif de cette équipe est-il gelé, et depuis quel match ?
     *
     * Règle (issue #32, ouverte depuis 2017) : dès qu'une équipe de la Coupe
     * Khoury Hanna a signé la fiche d'un de ses matchs, elle ne peut plus
     * recruter — l'objet est d'empêcher qu'elle se renforce en cours de
     * compétition.
     *
     * On se fie à `is_sign_team_dom/ext`, l'état de signature du camp
     * concerné. Attention à ne pas confondre avec `is_sign_match_*`, qui est
     * la signature de la feuille de match, bien plus tardive dans le
     * workflow (présents -> fiche équipe -> score -> feuille).
     *
     * Seule la saison en cours compte : une équipe KH garde son `id_equipe`
     * d'une saison à l'autre, et les matchs de la saison passée, archivés
     * (`match_status = 'ARCHIVED'`), ne la verrouillent plus.
     *
     * @return array|null null si l'effectif reste ouvert ; sinon le match qui
     *                    a déclenché le verrou (le plus ancien signé).
     */
    public function getSquadLock($idTeam): ?array
    {
        if (empty($idTeam) || !is_numeric($idTeam)) {
            return null;
        }
        $placeholders = implode(',', array_fill(0, count(self::CUP_LOCKED_MATCH_COMPETITIONS), '?'));
        $sql = "SELECT m.code_match,
                       m.date_reception,
                       c.libelle AS competition
                FROM matches m
                JOIN equipes e
                  ON e.id_equipe = ?
                 AND e.code_competition = ?
                JOIN competitions c ON c.code_competition = m.code_competition
                WHERE m.code_competition IN ($placeholders)
                  AND m.match_status != 'ARCHIVED'
                  AND (
                        (m.id_equipe_dom = e.id_equipe AND m.is_sign_team_dom = 1)
                     OR (m.id_equipe_ext = e.id_equipe AND m.is_sign_team_ext = 1)
                      )
                ORDER BY m.date_reception, m.code_match
                LIMIT 1";
        $bindings = array(
            array('type' => 'i', 'value' => (int)$idTeam),
            array('type' => 's', 'value' => self::CUP_LOCKED_TEAM_COMPETITION),
        );
        foreach (self::CUP_LOCKED_MATCH_COMPETITIONS as $code) {
            $bindings[] = array('type' => 's', 'value' => $code);
        }
        $rows = $this->sql_manager->execute($sql, $bindings);
        return empty($rows) ? null : $rows[0];
    }

    /**
     * État du verrou pour l'équipe COURANTE de la session (issue #32).
     *
     * Sert à l'écran « effectif » du responsable, qui masque les actions
     * d'ajout plutôt que de laisser l'utilisateur se heurter à un refus.
     * Le refus côté serveur reste la seule garantie : cet endpoint n'est
     * qu'un confort d'affichage.
     */
    public function getMySquadLock(): array
    {
        @session_start();
        $lock = $this->getSquadLock($_SESSION['id_equipe'] ?? null);
        return array(
            'locked' => $lock !== null,
            'match' => $lock === null ? null : $lock['code_match'],
            'date' => $lock === null ? null : $lock['date_reception'],
            'competition' => $lock === null ? null : $lock['competition'],
        );
    }

    /**
     * Coupe Isoardi (issue #467) : toute équipe du championnat masculin y est
     * inscrite, mais peut choisir de ne pas y participer. Le choix est
     * `equipes.is_cup_registered`, que le tirage des poules respecte.
     *
     * Le responsable (d'équipe, ou de club via le sélecteur d'équipe) peut
     * changer ce choix pendant la période d'inscription à la coupe Khoury
     * Hanna : mêmes dates de début et de fin, décision de la commission.
     */
    public const CUP_OPT_OUT_TEAM_COMPETITION = 'm';
    private const CUP_OPT_OUT_WINDOW_COMPETITION = 'kh';

    /**
     * Période de désinscription : celle des inscriptions en coupe KH, bornes
     * incluses (comme `Competition::is_registration_available`).
     * @throws Exception
     */
    public function getCupOptOutWindow(): array
    {
        $rows = $this->sql_manager->execute(
            "SELECT DATE_FORMAT(start_register_date, '%d/%m/%Y') AS start_date,
                    DATE_FORMAT(limit_register_date, '%d/%m/%Y') AS limit_date,
                    IFNULL(CURDATE() BETWEEN start_register_date AND limit_register_date, 0) AS is_open
             FROM competitions
             WHERE code_competition = ?",
            array(array('type' => 's', 'value' => self::CUP_OPT_OUT_WINDOW_COMPETITION)));
        return array(
            'start_date' => $rows[0]['start_date'] ?? null,
            'limit_date' => $rows[0]['limit_date'] ?? null,
            'is_open' => !empty($rows) && (int)$rows[0]['is_open'] === 1,
        );
    }

    /**
     * Participation de l'équipe COURANTE de la session à la coupe Isoardi.
     * @throws Exception
     */
    public function getMyCupRegistration(): array
    {
        $id_equipe = $this->getMySessionTeamId();
        $rows = $this->sql_manager->execute(
            "SELECT code_competition, is_cup_registered + 0 AS is_cup_registered
             FROM equipes
             WHERE id_equipe = ?",
            array(array('type' => 'i', 'value' => $id_equipe)));
        if (empty($rows)) {
            throw new Exception("Équipe introuvable !", 404);
        }
        $window = $this->getCupOptOutWindow();
        return array(
            'concerned' => $rows[0]['code_competition'] === self::CUP_OPT_OUT_TEAM_COMPETITION,
            'is_cup_registered' => (int)$rows[0]['is_cup_registered'] === 1,
            'is_open' => $window['is_open'],
            'start_date' => $window['start_date'],
            'limit_date' => $window['limit_date'],
        );
    }

    /**
     * Désinscrit (0) ou réinscrit (1) l'équipe courante de la coupe Isoardi.
     * @throws Exception
     */
    public function setMyCupRegistration($is_cup_registered = null): void
    {
        if (is_null($is_cup_registered) || trim((string)$is_cup_registered) === '') {
            throw new Exception("Le choix de participation à la coupe Isoardi est manquant !", 400);
        }
        $id_equipe = $this->getMySessionTeamId();
        (new UserManager())->assertCanManageTeam($id_equipe);
        $state = $this->getMyCupRegistration();
        if (!$state['concerned']) {
            throw new Exception("Seules les équipes du championnat masculin participent à la coupe Isoardi !", 400);
        }
        if (!$state['is_open']) {
            $period = empty($state['start_date']) || empty($state['limit_date'])
                ? "aucune période n'est ouverte"
                : "c'est possible du " . $state['start_date'] . " au " . $state['limit_date'];
            throw new Exception("La participation à la coupe Isoardi ne peut plus être changée : $period.", 403);
        }
        $flag = Generic::to_flag($is_cup_registered);
        if ($flag === ($state['is_cup_registered'] ? 1 : 0)) {
            return;
        }
        $this->sql_manager->execute(
            "UPDATE equipes SET is_cup_registered = ? WHERE id_equipe = ?",
            array(
                array('type' => 'i', 'value' => $flag),
                array('type' => 'i', 'value' => $id_equipe),
            ));
        $this->addActivity(
            "Équipe " . $this->getTeamName($id_equipe) . ($flag === 1
                ? " : réinscrite à la coupe Isoardi"
                : " : désinscrite de la coupe Isoardi"),
            $id_equipe);
    }

    /**
     * @throws Exception 403 si aucune équipe n'est sélectionnée
     */
    private function getMySessionTeamId(): int
    {
        @session_start();
        if (!UserManager::isTeamLeader() || empty($_SESSION['id_equipe'])) {
            throw new Exception("Aucune équipe n'est sélectionnée !", 403);
        }
        return Generic::parse_id($_SESSION['id_equipe'], "identifiant d'équipe");
    }

    public function getTeamName($idTeam)
    {
        if ($idTeam === 0) {
            return 'Non renseigné';
        }
        $sql = "SELECT 
        CONCAT(e.nom_equipe, '(',e.code_competition,')') AS team_name 
        FROM equipes e 
        WHERE e.id_equipe = ?";
        // Appelé avec l'id_team du client par set_leader, set_captain,
        // remove_from_team, saveTimeSlot, addPenalty… : lié (issue #355).
        $results = $this->sql_manager->execute($sql, array(
            array('type' => 'i', 'value' => Generic::parse_id($idTeam, "identifiant d'équipe")),
        ));
        return $results[0]['team_name'] ?? 'Non renseigné';
    }

    public function getMyTeamIdClub()
    {
        // Seul compte le rôle de responsable, admin ou non (issue #419).
        if (!UserManager::isTeamLeader()) {
            return false;
        }
        $sessionIdEquipe = $_SESSION['id_equipe'];
        $sql = "SELECT 
        e.id_club
        FROM equipes e
        WHERE e.id_equipe=$sessionIdEquipe";
        $results = $this->sql_manager->execute($sql);
        return $results[0]['id_club'];
    }

    public function getMyTeam()
    {
        if (!UserManager::isTeamLeader()) {
            throw new Exception("Seul un responsable d'équipe peut faire ça !");
        }
        $sessionIdEquipe = $_SESSION['id_equipe'];
        $sql = "SELECT 
                    e.code_competition, 
                    comp.libelle AS libelle_competition, 
                    e.nom_equipe, 
                    CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')) AS team_full_name,
                    e.id_club,
                    c.nom AS club,
                    e.id_equipe,
                    CONCAT(jresp.prenom, ' ', jresp.nom) AS responsable,
                    TO_BASE64(CONCAT(jresp.prenom, ' ', jresp.nom)) AS responsable_base64,
                    jresp.telephone AS telephone_1,
                    TO_BASE64(jresp.telephone) AS telephone_1_base64,
                    jsupp.telephone AS telephone_2,
                    TO_BASE64(jsupp.telephone) AS telephone_2_base64,
                    jresp.email,
                    TO_BASE64(jresp.email) AS email_base64,
                    GROUP_CONCAT(DISTINCT CONCAT(CONCAT(g.ville, ' - ', g.nom, ' - ', g.adresse, ' - ', g.gps), ' (',cr.jour, ' à ', cr.heure,')', IF(cr.has_time_constraint > 0, ' (CONTRAINTE HORAIRE FORTE)', ''), IFNULL(CONCAT(' [', g.remarques, ']'), '')) SEPARATOR ', ') AS gymnasiums_list,
                    e.web_site,
                    p.path_photo
                FROM equipes e 
                LEFT JOIN classements cl ON cl.id_equipe = e.id_equipe
                LEFT JOIN photos p ON p.id = e.id_photo
                JOIN clubs c ON c.id=e.id_club
                JOIN competitions comp ON comp.code_competition=IFNULL(cl.code_competition, e.code_competition)
                LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
                LEFT JOIN joueur_equipe jesupp ON jesupp.id_equipe=e.id_equipe AND jesupp.is_vice_leader+0 > 0
                LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
                LEFT JOIN joueurs jsupp ON jsupp.id=jesupp.id_joueur
                LEFT JOIN creneau cr ON cr.id_equipe = e.id_equipe
                LEFT JOIN gymnase g ON g.id=cr.id_gymnase
                WHERE e.id_equipe=$sessionIdEquipe        
                GROUP BY e.code_competition, 
                         comp.libelle,
                         e.nom_equipe,
                         CONCAT(e.nom_equipe, ' (', c.nom, ') (', comp.libelle, ')', IFNULL(CONCAT('(', cl.division, ')'), '')),
                         e.id_club, 
                         c.nom, 
                         e.id_equipe, 
                         CONCAT(jresp.prenom, ' ', jresp.nom), 
                         jresp.telephone, 
                         jsupp.telephone,
                         jresp.email, 
                         e.web_site, 
                         p.path_photo
                ORDER BY comp.libelle, 
                         c.nom,
                         nom_equipe";
        return $this->sql_manager->execute($sql);
    }

    public function getTeamEmail($id)
    {
        $sql = "SELECT j.email 
        FROM joueurs j 
        JOIN joueur_equipe je ON 
                                je.id_equipe = $id 
                                AND je.id_joueur = j.id 
                                AND je.is_leader+0 > 0";
        $results = $this->sql_manager->execute($sql);
        if (count($results) != 1) {
            throw new Exception("Impossible de récupérer l'email du responsable d'équipe !");
        }
        $data = $results[0];
        return $data['email'];
    }

    /**
     * Fiche équipe (#431) : un administrateur les consulte toutes ; un compte
     * lié à des équipes (users_teams, équipe courante) ou à des clubs, celles
     * de ses équipes et des équipes de ses clubs, et celles de leurs
     * adversaires : un match confirmé ou non (pas archivé), championnat comme
     * coupe et phases finales.
     *
     * Avant, seuls comptaient l'équipe COURANTE et ses matchs CONFIRMÉS : en
     * début de saison, aucun match n'est confirmé, et plus personne ne voyait
     * la fiche d'un adversaire. Les autres équipes du compte et les
     * responsables de club étaient ignorés.
     * @throws Exception
     */
    public function isTeamSheetAllowedForUser($idTeam): bool
    {
        if (UserManager::isAdmin()) {
            return true;
        }
        if (!UserManager::is_connected()) {
            return false;
        }
        $idTeam = Generic::parse_id($idTeam, "identifiant d'équipe");
        $user_manager = new UserManager();
        // ses équipes et celles de ses clubs
        if ($user_manager->canManageTeam($idTeam)) {
            return true;
        }
        $team_ids = $user_manager->getMyLedTeamIds();
        $club_ids = UserManager::isClubLeader() ? (new Club())->getMyClubIds() : array();
        if (empty($team_ids) && empty($club_ids)) {
            return false;
        }
        $bindings = array(
            array('type' => 'i', 'value' => $idTeam),
            array('type' => 'i', 'value' => $idTeam),
        );
        $mine = array();
        if (!empty($team_ids)) {
            $mine[] = "mine.id_equipe IN (" . implode(',', array_fill(0, count($team_ids), '?')) . ")";
            foreach ($team_ids as $id) {
                $bindings[] = array('type' => 'i', 'value' => (int)$id);
            }
        }
        if (!empty($club_ids)) {
            $mine[] = "mine.id_club IN (" . implode(',', array_fill(0, count($club_ids), '?')) . ")";
            foreach ($club_ids as $id) {
                $bindings[] = array('type' => 'i', 'value' => (int)$id);
            }
        }
        // un match de l'équipe demandée, dont l'autre équipe est l'une des siennes
        $sql = "SELECT 1
                FROM matches m
                JOIN equipes mine ON mine.id_equipe IN (m.id_equipe_dom, m.id_equipe_ext)
                WHERE ? IN (m.id_equipe_dom, m.id_equipe_ext)
                  AND mine.id_equipe <> ?
                  AND m.match_status IN ('CONFIRMED', 'NOT_CONFIRMED')
                  AND (" . implode(' OR ', $mine) . ")
                LIMIT 1";
        return !empty($this->sql_manager->execute($sql, $bindings));
    }

    /**
     * @throws Exception
     */
    public function team_exists(string $code_competition, string $new_team_name, int $id_club): bool
    {
        $sql = "SELECT * 
                FROM equipes 
                WHERE code_competition = ?
                AND nom_equipe = ?
                AND id_club = ?";
        $bindings = array(
            array('type' => 's', 'value' => $code_competition),
            array('type' => 's', 'value' => $new_team_name),
            array('type' => 'i', 'value' => $id_club),
        );
        return count($this->sql_manager->execute($sql, $bindings)) > 0;
    }

    /**
     * @throws Exception
     */
    public function get_by_name(string $code_competition, string $new_team_name, int $id_club)
    {
        $sql = $this->getSql("e.code_competition = ?
                                    AND e.nom_equipe = ?
                                    AND e.id_club = ?");
        $bindings = array(
            array('type' => 's', 'value' => $code_competition),
            array('type' => 's', 'value' => $new_team_name),
            array('type' => 'i', 'value' => $id_club),
        );
        $results = $this->sql_manager->execute($sql, $bindings);
        return $results[0];
    }

    /**
     * @throws Exception
     */
    public function download_calendar($id=null)
    {
        require_once __DIR__ . '/MatchMgr.php';
        $match = new MatchMgr();
        if (empty($id)) {
            @session_start();
            if (!empty($_SESSION['id_equipe'])) {
                $id = $_SESSION['id_equipe'];
            } else {
                throw new Exception("Utilisateur non connecté ou non associé à une équipe !");
            }
        }
        // `get_matches()` prend une clause WHERE toute faite : on ne peut pas y
        // lier de paramètre, donc on valide $id avant de l'y placer. Sans ça,
        // `?id=695 OR 1=1` renvoyait le calendrier de toutes les équipes sur un
        // endpoint public (issue #270).
        if (!is_numeric($id)) {
            throw new Exception("Identifiant d'équipe invalide !");
        }
        $id = (int)$id;
        $matches = $match->get_matches("(id_equipe_dom = $id OR id_equipe_ext = $id) AND match_status NOT IN ('ARCHIVED')");
        if (count($matches) == 0) {
            throw new Exception("Il n'y a pas de match pour cette compétition/division !");
        }
        $delimiter = ";";
        $filename = "matchs.csv";
        // Create a file pointer
        $f = fopen('php://memory', 'w');
        //add BOM to fix UTF-8 in Excel
        fputs($f, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
        // Set column headers
        function filter_hidden_csv_fields($var): bool
        {
            return in_array($var, array(
                'code_match',
                'libelle_competition',
                'division',
                'equipe_dom',
                'equipe_ext',
                'heure_reception',
                'gymnasium',
                'date_reception',
                'note',
                'report_status',
                'match_status',
                'email_dom',
                'email_ext',
            ));
        }
        $fields = array_keys(array_filter($matches[0], 'filter_hidden_csv_fields', ARRAY_FILTER_USE_KEY));
        fputcsv($f, $fields, $delimiter);
        // Output each row of the data, format line as csv and write to file pointer
        foreach ($matches as $match_item) {
            fputcsv($f, array_values(array_filter($match_item, 'filter_hidden_csv_fields', ARRAY_FILTER_USE_KEY)), $delimiter);
        }
        // Move back to beginning of file
        fseek($f, 0);
        // Set headers to download file rather than displayed
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '";');
        //output all remaining data on a file pointer
        fpassthru($f);
        exit;
    }

    /**
     * @param $id_team
     * @param $email
     * @return array
     * @throws Exception
     */
    public function load_register($id_team, $email): array
    {
        $team = $this->getRegisterTeamInfo($id_team);
        if(strtolower($team['leader_email']) !== strtolower(trim($email))) {
            throw new Exception("l'email saisi ne correspond pas à l'email de contact de l'équipe !");
        }
        return $team;
    }

    /**
     * Pré-remplissage du formulaire de réengagement pour une équipe du club
     * du responsable connecté (issue #249). Contrairement à load_register(),
     * pas de défi par email : l'appartenance de l'équipe au club fait autorité.
     * @throws Exception
     */
    public function load_register_for_my_club($id_team): array
    {
        require_once __DIR__ . '/Club.php';
        (new Club())->assertManagesTeam($id_team);
        return $this->getRegisterTeamInfo($id_team);
    }

    /**
     * @throws Exception
     */
    private function getRegisterTeamInfo($id_team): array|int|string|null
    {
        $bindings = array();
        $bindings[] = array('type' => 'i', 'value' => $id_team);
        $results = $this->sql_manager->execute("
        SELECT
            jresp.nom AS leader_name,
            jresp.prenom AS leader_first_name,
            jresp.email AS leader_email,
            jresp.telephone AS leader_phone,
            g1.id AS id_court_1,
            cr1.jour AS day_court_1,
            cr1.heure AS hour_court_1,
            g2.id AS id_court_2,
            cr2.jour AS day_court_2,
            cr2.heure AS hour_court_2
        FROM equipes e 
        JOIN clubs c ON c.id=e.id_club
        LEFT JOIN joueur_equipe jeresp ON jeresp.id_equipe=e.id_equipe AND jeresp.is_leader+0 > 0
        LEFT JOIN joueurs jresp ON jresp.id=jeresp.id_joueur
        LEFT JOIN creneau cr1 ON cr1.id_equipe = e.id_equipe AND cr1.usage_priority=1
        LEFT JOIN creneau cr2 ON cr2.id_equipe = e.id_equipe AND cr2.usage_priority=2
        LEFT JOIN gymnase g1 ON g1.id=cr1.id_gymnase
        LEFT JOIN gymnase g2 ON g2.id=cr2.id_gymnase
        WHERE e.id_equipe = ?
        ORDER BY nom_equipe", $bindings);
        if(count($results) !== 1) {
            throw new Exception("Pas d'informations trouvées pour cette équipe !");
        }
        return $results[0];
    }

    /**
     * @throws Exception
     */
    public function get_user_team_by_user($login): array|int|string|null
    {
        $sql = "SELECT * FROM users_teams WHERE user_id IN (SELECT id FROM comptes_acces WHERE login = ?) ";
        $bindings = array(
            array('type' => 's', 'value' => $login),
        );
        return $this->sql_manager->execute($sql, $bindings);
    }


}
