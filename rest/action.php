<?php
// Parametres du cookie de session (HttpOnly, Secure, SameSite) : doit
// passer AVANT le premier session_start(), d'ou cette place en tete de
// point d'entree (issue #292).
require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/raw_sql_guard.php';
require_once __DIR__ . '/trim_parameters.php';
require_once __DIR__ . '/error_response.php';
require_once __DIR__ . '/json_response.php';
header('Access-Control-Allow-Origin: *');


/**
 * Contrôle d'accès des endpoints REST — refus par défaut (issues #268, #270).
 *
 * `rest/action.php` dispatche n'importe quelle méthode publique des classes
 * routées : la liste des actions autorisées et leur niveau vivent dans
 * `rest/access.php`. Une action absente est refusée, qu'elle existe ou non.
 *
 * @throws Exception 403 si l'action est inconnue ou le niveau insuffisant
 */
function assert_action_allowed(string $class_name, string $action_name): void
{
    $access = require __DIR__ . '/access.php';
    $level = $access[$class_name][$action_name] ?? null;
    if ($level === null) {
        throw new Exception("Action inconnue ou non autorisée !", 403);
    }
    if ($level === 'public') {
        return;
    }
    require_once __DIR__ . "/../classes/UserManager.php";
    if (!UserManager::is_connected()) {
        throw new Exception("Connexion requise pour cette action !", 403);
    }
    if ($level === 'admin' && !UserManager::isAdmin()) {
        throw new Exception("Action réservée aux administrateurs !", 403);
    }
}

function exclude_ignored_parameters(array $parameters): array
{
    return array_filter($parameters, function ($key) {
        return !in_array($key, array('_dc', 'page', 'start', 'limit', '_end', '_order', '_sort', '_start'));
    }, ARRAY_FILTER_USE_KEY);
}

function filter_pagination_parameters(array $parameters): array
{
    return array_filter($parameters, function ($key) {
        return in_array($key, array('_end', '_start'));
    }, ARRAY_FILTER_USE_KEY);
}

function filter_sort_order_parameters(array $parameters): array
{
    return array_filter($parameters, function ($key) {
        return in_array($key, array('_order', '_sort'));
    }, ARRAY_FILTER_USE_KEY);
}

function get_pagination_parameters(): ?array
{
    $parameters = filter_input_array(INPUT_GET);
    if(is_null($parameters)) {
        return null;
    }
    $parameters = filter_pagination_parameters($parameters);
    if (count($parameters) != 2) {
        return null;
    }
    return $parameters;
}

function get_sorter_parameters(): ?array
{
    $parameters = filter_input_array(INPUT_GET);
    if(is_null($parameters)) {
        return null;
    }
    $parameters = filter_sort_order_parameters($parameters);
    if (count($parameters) != 2) {
        return null;
    }
    return $parameters;
}

function filter_results_by_pagination(mixed $results, array $pagination)
{
    return array_slice($results, $pagination['_start'], $pagination['_end'] - $pagination['_start'] + 1);
}

function sort_results(mixed $results, array $sorter)
{
    usort($results, function ($a, $b) use ($sorter) {
        if ($sorter['_sort'] == 'date_reception') {
            $a[$sorter['_sort']] = strtotime($a[$sorter['_sort']]);
            $b[$sorter['_sort']] = strtotime($b[$sorter['_sort']]);
            if ($sorter['_order'] === 'ASC') {
                return $a[$sorter['_sort']] - $b[$sorter['_sort']];
            } else {
                return $b[$sorter['_sort']] - $a[$sorter['_sort']];
            }
        }
        if ($sorter['_order'] === 'ASC') {
            return strcmp($a[$sorter['_sort']], $b[$sorter['_sort']]);
        } else {
            return -strcmp($a[$sorter['_sort']], $b[$sorter['_sort']]);
        }
    });
    return $results;
}

try {
    $url = parse_url(filter_input(INPUT_SERVER, 'REQUEST_URI'), PHP_URL_PATH);
    $url = str_replace('/rest/action.php/', '', $url);
    $args = explode('/', $url);
    if (count($args) !== 2) {
        throw new Exception("Mauvais format d'url $url !");
    }
    $class_name = $args[0];
    $action_name = $args[1];
    // Garde d'autorisation AVANT toute instanciation ou exécution (issue #268)
    assert_action_allowed($class_name, $action_name);
    // Lectures publiques : session lue sans verrou, pour que les appels
    // parallèles d'une même page ne s'attendent plus (ReadOnlySession)
    require_once __DIR__ . '/../classes/ReadOnlySession.php';
    $access_levels = require __DIR__ . '/access.php';
    if (ReadOnlySession::eligible($_SERVER['REQUEST_METHOD'] ?? '', $class_name,
        $access_levels[$class_name][$action_name] ?? '')) {
        ReadOnlySession::start();
    }
    switch ($class_name) {
        case 'activity':
            require_once __DIR__ . "/../classes/Activity.php";
            $manager = new Activity();
            break;
        case 'alerts':
            require_once __DIR__ . "/../classes/Alerts.php";
            $manager = new Alerts();
            break;
        case 'blacklistcourt':
            require_once __DIR__ . "/../classes/BlackListCourt.php";
            $manager = new BlackListCourt();
            break;
        case 'blacklistdate':
            require_once __DIR__ . "/../classes/BlackListDate.php";
            $manager = new BlackListDate();
            break;
        case 'blacklistteam':
            require_once __DIR__ . "/../classes/BlackListTeam.php";
            $manager = new BlackListTeam();
            break;
        case 'blacklistteams':
            require_once __DIR__ . "/../classes/BlackListTeams.php";
            $manager = new BlackListTeams();
            break;
        case 'bilan':
            require_once __DIR__ . "/../classes/Bilan.php";
            $manager = new Bilan();
            break;
        case 'calendarevents':
            require_once __DIR__ . "/../classes/CalendarEvents.php";
            $manager = new CalendarEvents();
            break;
        case 'club':
            require_once __DIR__ . "/../classes/Club.php";
            $manager = new Club();
            break;
        case 'competition':
            require_once __DIR__ . "/../classes/Competition.php";
            $manager = new Competition();
            break;
        case 'configuration':
            require_once __DIR__ . "/../classes/Configuration.php";
            $manager = new Configuration();
            break;
        case 'court':
            require_once __DIR__ . "/../classes/Court.php";
            $manager = new Court();
            break;
        case 'database':
            require_once __DIR__ . "/../classes/Database.php";
            $manager = new Database();
            break;
        case 'emails':
            require_once __DIR__ . "/../classes/Emails.php";
            $manager = new Emails();
            break;
        case 'generic':
            require_once __DIR__ . "/../classes/Generic.php";
            $manager = new Generic();
            break;
        case 'halloffame':
            require_once __DIR__ . "/../classes/HallOfFame.php";
            $manager = new HallOfFame();
            break;
        case 'limitdate':
            require_once __DIR__ . "/../classes/LimitDate.php";
            $manager = new LimitDate();
            break;
        case 'matchmgr':
            require_once __DIR__ . "/../classes/MatchMgr.php";
            $manager = new MatchMgr();
            break;
        case 'news':
            require_once __DIR__ . "/../classes/News.php";
            $manager = new News();
            break;
        case 'photo':
            require_once __DIR__ . "/../classes/Photo.php";
            $manager = new Photo();
            break;
        case 'player':
            require_once __DIR__ . "/../classes/Players.php";
            $manager = new Players();
            break;
        case 'rank':
            require_once __DIR__ . "/../classes/Rank.php";
            $manager = new Rank();
            break;
        case 'register':
            require_once __DIR__ . "/../classes/Register.php";
            $manager = new Register();
            break;
        case 'registry':
            require_once __DIR__ . "/../classes/Registry.php";
            $manager = new Registry();
            break;
        case 'rules':
            require_once __DIR__ . "/../classes/RulesDocument.php";
            $manager = new RulesDocument();
            break;
        case 'sanction':
            require_once __DIR__ . "/../classes/Sanction.php";
            $manager = new Sanction();
            break;
        case 'sqlmanager':
            require_once __DIR__ . "/../classes/SqlManager.php";
            $manager = new SqlManager();
            break;
        case 'team':
            require_once __DIR__ . "/../classes/Team.php";
            $manager = new Team();
            break;
        case 'timeslot':
            require_once __DIR__ . "/../classes/TimeSlot.php";
            $manager = new TimeSlot();
            break;
        case 'usermanager':
            require_once __DIR__ . "/../classes/UserManager.php";
            $manager = new UserManager();
            break;
        case 'commission':
            require_once __DIR__ . "/../classes/Commission.php";
            $manager = new Commission();
            break;
        default:
            throw new Exception("Classe non définie pour l'url $url !");

    }
    switch (filter_input(INPUT_SERVER, 'REQUEST_METHOD')) {
        case 'POST':
            $parameters = filter_input_array(INPUT_POST);
            if (empty($parameters)) {
                $parameters = array();
            }
            $parameters = exclude_ignored_parameters($parameters);
            // Saisies sans blancs de début et de fin (issue #452)
            $parameters = trim_text_parameters($parameters);
            assert_no_raw_sql_parameter($manager, $action_name, $parameters);
            $result = call_user_func_array(
                array($manager, $action_name),
                $parameters);
            // Une écriture ne renvoie rien au client, sauf si elle rend un
            // compte rendu explicite (`message` + `report`, issue #394). Les
            // valeurs de retour ordinaires (identifiant créé…) restent
            // internes : on ne les expose pas par mégarde.
            if (is_array($result) && array_key_exists('report', $result)) {
                send_json(array(
                    'success' => true,
                    'message' => $result['message'] ?? 'Modification OK',
                    'report' => $result['report'],
                ));
                exit(0);
            }
            break;
        case 'GET':
            $parameters = filter_input_array(INPUT_GET);
            if (empty($parameters)) {
                $parameters = array();
            }
            $parameters = exclude_ignored_parameters($parameters);
            assert_no_raw_sql_parameter($manager, $action_name, $parameters);
            $results = call_user_func_array(
                array($manager, $action_name),
                $parameters);
            header('Access-Control-Expose-Headers: X-Total-Count');
            header('X-Total-Count: ' . count($results));
            $sorter = get_sorter_parameters();
            if (!empty($sorter)) {
                $results = sort_results($results, $sorter);
            }
            $pagination = get_pagination_parameters();
            if (!empty($pagination)) {
                $results = filter_results_by_pagination($results, $pagination);
            }
            send_json($results);
            exit(0);
        case 'PUT':
        case 'DELETE':
        default:
            throw new Exception("Méthode HTTP non définie !");
    }
    send_json(array(
        'success' => true,
        'message' => 'Modification OK'
    ));
} catch (Exception $exception) {
    // Plus de message MySQL brut ni d'errno en code HTTP (issue #355).
    [$resp_code, $client_message] = client_error_response($exception);
    switch ($resp_code) {
        case 401:
            // redirect to login page
            // Derriere un reverse proxy, REQUEST_URI a perdu le prefixe du site.
            header('Location: ' . ufolep_url('/pages/home.html#/login?redirect=' . urlencode(ufolep_url($_SERVER['REQUEST_URI'])) . '&reason=' . urlencode($client_message)));
            exit(0);
        case 201:
        case 200:
            http_response_code($resp_code);
            send_json(array(
                'success' => true,
                'message' => $client_message
            ));
            break;
        default:
            http_response_code($resp_code);
            send_json(array(
                'success' => false,
                'message' => $client_message
            ));
            error_log($exception->getMessage());
            break;
    }

}
catch (ArgumentCountError $argumentCountError) {
    http_response_code(500);
    send_json(array(
        'success' => false,
        // la signature de la méthode n'a rien à faire chez le client
        'message' => "Paramètres manquants pour cette action !"
    ));

}
catch (Error $error) {
    // TypeError (argument typé `int` reçu `12 OR 1=1`), paramètre nommé
    // inconnu… : fatale sinon, avec la trace en réponse si display_errors.
    error_log(get_class($error) . ': ' . $error->getMessage());
    http_response_code(400);
    send_json(array(
        'success' => false,
        'message' => "Paramètres invalides pour cette action !"
    ));
}