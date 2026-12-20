<?php

/**
 * Contrôle d'accès des endpoints REST (issues #268 puis #270).
 *
 * REFUS PAR DÉFAUT : `rest/action.php` dispatche n'importe quelle méthode
 * publique des classes routées — soit plus de 400 points d'entrée. Toute action
 * absente de cette liste est refusée (403), qu'elle existe ou non.
 *
 * C'est l'inverse de la première version (#268), qui listait les actions
 * d'administration : construite depuis ce que les frontends appellent, elle
 * laissait ouvertes les ~99 méthodes publiques qu'aucun frontend n'appelle,
 * dont `sqlmanager/execute` — exécution de SQL arbitraire sans authentification.
 *
 * Trois niveaux :
 *   'public' — aucune connexion requise
 *   'user'   — connexion requise ; les contrôles fins (responsable d'équipe,
 *              responsable de club, propriété de l'objet) restent dans les
 *              méthodes elles-mêmes, qui les font déjà
 *   'admin'  — réservé aux administrateurs
 *
 * Règle appliquée : les lectures sont publiques, sauf celles qui exposent des
 * données personnelles ou scopées à la session ; les écritures exigent une
 * connexion ; les actions d'administration exigent le rôle admin.
 *
 * POUR AJOUTER UN ENDPOINT : l'inscrire ici, sinon il répondra 403. Vérifier
 * qu'il n'est pas appelé via une URL construite dynamiquement — par exemple
 * `pages/components/panel/Players.js` fait `/rest/action.php/player/${action}`,
 * ce qu'un grep sur les littéraux ne voit pas.
 *
 * @return array<string, array<string, string>> classe => action => niveau
 */
return array(
    'activity' => array(
        'getActivity' => 'user',
    ),
    'alerts' => array(
        'getAlerts' => 'user',
        'getInfos' => 'user',
    ),
    'bilan' => array(
        'getBilanData' => 'admin',
    ),
    'blacklistcourt' => array(
        'delete' => 'admin',
        'getBlacklistGymnase' => 'admin',
        'getMyClubBlacklistGymnase' => 'user',
        'getMyClubGymnasiums' => 'user',
        'removeBlacklistGymnase' => 'user',
        'saveBlacklistGymnase' => 'user',
    ),
    'blacklistdate' => array(
        'delete' => 'admin',
        'getBlacklistDate' => 'admin',
        'saveBlacklistDate' => 'admin',
    ),
    'blacklistteam' => array(
        'delete' => 'admin',
        'getBlacklistTeam' => 'admin',
        'getMyClubBlacklistTeam' => 'user',
        'removeBlacklistTeam' => 'user',
        'saveBlacklistTeam' => 'user',
    ),
    'blacklistteams' => array(
        'delete' => 'admin',
        'getBlacklistTeams' => 'admin',
        'saveBlacklistTeams' => 'admin',
    ),
    'calendarevents' => array(
        'deleteCalendarEvent' => 'admin',
        'getAllCalendarEvents' => 'admin',
        'saveCalendarEvent' => 'admin',
        'getCalendarEvents' => 'public',
    ),
    'club' => array(
        'createClubAccount' => 'admin',
        'deleteClubs' => 'admin',
        'getAccountCandidates' => 'admin',
        'saveClub' => 'admin',
        // public jusqu'à #354 : emails des comptes, téléphones des référents
        'get' => 'admin',
        'getClubList' => 'public',
        'getMyClubTeams' => 'user',
        // #542 : responsable pressenti choisi parmi les joueurs du club
        'getMyClubPlayers' => 'user',
        'getMyClubs' => 'user',
    ),
    'commission' => array(
        'attribution' => 'admin',
        'delete' => 'admin',
        'save_with_args' => 'admin',
        'get' => 'public',
        'getByDivision' => 'public',
    ),
    'competition' => array(
        'delete' => 'admin',
        'delete_blacklist_by_city' => 'admin',
        'delete_friendships' => 'admin',
        'get_blacklist_by_city' => 'admin',
        'get_city' => 'admin',
        'get_friendships' => 'admin',
        'resetCompetition' => 'admin',
        'saveCompetition' => 'admin',
        'save_blacklist_by_city' => 'admin',
        'save_friendships' => 'admin',
        'getCompetitions' => 'public',
    ),
    'configuration' => array(
        'getRegisterSettings' => 'public',
    ),
    'court' => array(
        'delete' => 'admin',
        'saveGymnasium' => 'admin',
        'getGymnasiums' => 'public',
        // #542 : un responsable de club ajoute son gymnase (contrôle dans la méthode)
        'createGymnasiumForMyClub' => 'user',
    ),
    'emails' => array(
        'get' => 'admin',
        'insert_email_team_recap' => 'admin',
        'retry_error_emails' => 'admin',
        // un message précis (issue #314)
        'resend_email' => 'admin',
        'get_email_status' => 'admin',
        'get_team_emails' => 'user',
        'mark_all_read' => 'user',
        'set_read_status' => 'user',
        // formulaire de contact (issue #526) : ouvert à tous, protégé par
        // champ piège, durée minimale et plafonds d'envois dans la méthode
        'send_contact_message' => 'public',
    ),
    'halloffame' => array(
        'delete' => 'admin',
        'generateHallOfFameFromMatches' => 'admin',
        'getHallOfFame' => 'admin',
        'saveHallOfFame' => 'admin',
        'download_diploma' => 'public',
        'getHallOfFameDisplay' => 'public',
    ),
    'limitdate' => array(
        'delete' => 'admin',
        'saveLimitDate' => 'admin',
        'getLimitDates' => 'public',
    ),
    'matchmgr' => array(
        'archiveMatch' => 'admin',
        'certify_match' => 'admin',
        'certify_matchs' => 'admin',
        'confirmMatch' => 'admin',
        'delete' => 'admin',
        'delete_match_player' => 'admin',
        'flip_matchs' => 'admin',
        'saveMatch' => 'admin',
        'unconfirmMatch' => 'admin',
        'getLastResults' => 'public',
        'getLastResultsSummary' => 'public',
        'getMatches' => 'public',
        'getMatchesOfTheDay' => 'public',
        'getToScheduleMatches' => 'public',
        'getWeekMatches' => 'public',
        'get_match' => 'public',
        'get_match_by_code_match' => 'public',
        // workflow de report (utils/reportUtils.js, URL construite
        // dynamiquement) : équipe du match et état vérifiés dans MatchMgr
        'acceptReport' => 'user',
        'askForReport' => 'user',
        'giveReportDate' => 'user',
        'refuseReport' => 'user',
        // chronologie de la demande de report (#498) : commission ou équipe du match
        'get_report_history' => 'user',
        'get_match_journal' => 'admin',
        'getMatchPlayers' => 'user',
        'getMatchReadAccess' => 'user',
        'getMesMatches' => 'user',
        'getMyClubMatches' => 'user',
        'getMyPendingMatchActions' => 'user',
        'getNotMatchPlayers' => 'user',
        'getReinforcementPlayers' => 'user',
        'get_available_dates_for_match' => 'user',
        // public jusqu'à #351 : livrait tous les sondages sans connexion
        'get_survey' => 'user',
        'manage_match_players' => 'user',
        'modify_match_date' => 'user',
        'save_match' => 'user',
        'save_survey' => 'user',
        'sign_match_sheet' => 'user',
        'sign_team_sheet' => 'user',
        // page de match unique (#490) : version du match, annulation de sa
        // signature ; équipe du match et état vérifiés dans MatchMgr
        'get_match_version' => 'user',
        'unsign_match_sheet' => 'user',
        'unsign_team_sheet' => 'user',
    ),
    'news' => array(
        'deleteNews' => 'admin',
        'getAllNews' => 'admin',
        'saveNews' => 'admin',
        'getLastNews' => 'public',
    ),
    'photo' => array(
        'get_photo' => 'public',
    ),
    'player' => array(
        'addPlayersToClub' => 'admin',
        'addPlayersToTeam' => 'admin',
        'delete_players' => 'admin',
        'mergePlayers' => 'admin', // issue #409
        'getPlayers' => 'admin',
        'get_players_by_team' => 'admin',
        'savePlayer' => 'admin',
        'addPlayerToMyTeam' => 'user',
        'createLeaderAccount' => 'user',
        'get' => 'user',
        'getLivePlayersFromTeam' => 'user',
        'getMyPlayers' => 'user',
        'remove_from_team' => 'user',
        'set_captain' => 'user',
        'set_leader' => 'user',
        'set_playing' => 'user',
        'set_vice_leader' => 'user',
        'update_from_licence_file' => 'user',
        'update_player' => 'user',
        'uploadPhoto' => 'user',
    ),
    'rank' => array(
        'getRank' => 'public',
        // écran public « Archives » (issue #435) : classements figés, ou
        // reconstitués, et résultats des demi-saisons passées
        'getArchivePeriods' => 'public',
        'getArchivedRank' => 'public',
        'getArchivedResults' => 'public',
        'decrementReportCount' => 'admin',
        // classement de la demi-saison figé avant d'être effacé (issue #435)
        'freezeRanks' => 'admin',
        'incrementReportCount' => 'admin',
        'delete' => 'admin',
        'getRanks' => 'admin',
        'getRanksByCompetitionGroupedByDivision' => 'admin',
        'getUnassignedTeams' => 'admin',
        'removeFromDivision' => 'admin',
        'saveCupPoolAssignments' => 'admin',
        'saveFinalsHostDraw' => 'admin',
        'saveFullFinalsDraw' => 'admin',
        'saveRank' => 'admin',
        'updateRanksBatch' => 'admin',
        'getCupCompetitions' => 'public',
        'getCupDrawData' => 'public',
        'getCupFinalsDraw' => 'public',
        'getCupPoolAssignments' => 'public',
        'getDivisions' => 'public',
        'getDivisionsFromCompetition' => 'public',
        'getFinalsDrawRaw' => 'public',
        'getFinalsDrawResolved' => 'public',
        'getFinalsHostDraw' => 'public',
        'getKHCupDrawData' => 'public',
        'getTeamsForCupDraw' => 'public',
        'sort_cup_rank' => 'public',
    ),
    'register' => array(
        'create_teams_and_accounts' => 'admin',
        'delete' => 'admin',
        'fill_ranks' => 'admin',
        'apply_registered_timeslots' => 'admin', // issue #409
        'send_membership_fees_to_accounting' => 'admin', // issue #417
        'get_register' => 'admin',
        'refuseRegistration' => 'admin',
        'set_up_season' => 'admin',
        'unvalidateRegistration' => 'admin',
        'validateRegistration' => 'admin',
        'deleteMyClubRegistration' => 'user',
        'getMyClubRegistrations' => 'user',
        // Liste publique de l'accueil (issue #379) : colonnes en liste blanche
        // (Register::PUBLIC_REGISTRATION_FIELDS), rien sur les personnes.
        'getPublicRegistrations' => 'public',
        'register' => 'user',
    ),
    'registry' => array(
        'delete' => 'admin',
        'get' => 'admin',
        'save_with_args' => 'admin',
    ),
    // Règlements lus dans le dossier Google Drive (issue #342) : publics comme
    // les pages qu'ils remplacent ; les adresses Google, elles, ne sortent pas
    // du serveur.
    'rules' => array(
        'getRules' => 'public',
        'getRulesList' => 'public',
        'getRulesPdf' => 'public',
    ),
    // Sanctions : manquements constatés, puis appliqués ou levés en réunion
    // de fin de demi-saison (issue #475)
    'sanction' => array(
        'applySanctions' => 'admin',
        'deleteSanctions' => 'admin',
        'getSanctionCatalog' => 'admin',
        'getSanctions' => 'admin',
        'liftSanctions' => 'admin',
        'reopenSanctions' => 'admin',
        'saveSanction' => 'admin',
        // listes publiques de matchs (issue #477) : équipe, motif, sanction,
        // statut ; jamais le commentaire de la commission
        'getMatchSanctions' => 'public',
    ),
    'team' => array(
        'delete' => 'admin',
        'getRankTeams' => 'admin',
        'getTeams' => 'admin',
        'download_calendar' => 'public',
        'getActiveTeams' => 'public',
        'getTeam' => 'public',
        'getWebSites' => 'public',
        'getMyTeam' => 'user',
        // Verrouillage de l'effectif en Coupe Khoury Hanna (issue #32) : l'écran
        // de l'effectif s'en sert pour masquer les actions d'ajout. Le refus
        // reste appliqué côté serveur, ceci n'est qu'un confort d'affichage.
        'getMySquadLock' => 'user',
        // Désinscription de la coupe Isoardi par le responsable (issue #467) ;
        // la période et l'équipe sont vérifiées dans la méthode.
        'getMyCupRegistration' => 'user',
        'setMyCupRegistration' => 'user',
        'load_register_for_my_club' => 'user',
        'saveTeam' => 'user',
    ),
    'timeslot' => array(
        'delete' => 'admin',
        'getTimeSlots' => 'admin',
        'getWeekSchedule' => 'admin',
        'removeTimeSlot' => 'user',
        'saveTimeSlot' => 'user',
        'get_my_timeslots' => 'public',
    ),
    'usermanager' => array(
        'deleteUsers' => 'admin',
        'getUserClubIds' => 'admin',
        'getUserTeamIds' => 'admin',
        'getUsers' => 'admin',
        'get_users_for_act_as' => 'admin',
        'reset_password' => 'admin',
        'saveUser' => 'admin',
        'setAdmin' => 'admin',
        // rattachement manuel compte ↔ personne (issue #331)
        'getPersonCandidates' => 'admin',
        'linkAccountToPerson' => 'admin',
        'switch_to_user' => 'admin',
        'updateUserClubs' => 'admin',
        'updateUserTeams' => 'admin',
        'getCurrentUserDetails' => 'public',
        'logout' => 'public',
        'modifierMonMotDePasse' => 'public',
        'request_reset_password' => 'public',
        'reset_my_password' => 'public',
        'attachClubTeamLeader' => 'user',
        'detachClubTeamLeader' => 'user',
        'getMyClubTeamLeaders' => 'user',
        'getMyManageableTeams' => 'user',
        'getMyPreferences' => 'user',
        'saveMyPreferences' => 'user',
        'switchCurrentUserClub' => 'user',
        'switchCurrentUserTeam' => 'user',
        'switch_back_to_admin' => 'user',
        'switch_to_club_team_leader' => 'user',
    ),
);
