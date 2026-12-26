<?php

/**
 * Session en lecture seule, pour les lectures publiques (GET) du site.
 *
 * POURQUOI
 *
 * Le gestionnaire de sessions de PHP (fichiers) pose un verrou exclusif sur le
 * fichier de session de `session_start()` jusqu'à la fin de la requête, et le
 * code n'appelle jamais `session_write_close()` (environ 95 `@session_start()`
 * répartis dans les classes). Les appels d'un même navigateur passent donc un
 * par un : la page d'accueil en lance huit en parallèle, et la prod mettait
 * 2,4 s à répondre à six appels portant le cookie de session, contre 1 s sans.
 *
 * COMMENT
 *
 * `start()` lit la session une fois, avec `read_and_close` (verrou relâché
 * aussitôt), puis installe un gestionnaire qui resservira ces données à chaque
 * `@session_start()` suivant, sans fichier ni verrou, et qui ignore toute
 * écriture. Les classes n'ont pas à changer.
 *
 * AUCUN COOKIE
 *
 * Une lecture ne pose jamais de `PHPSESSID`, ni nouveau, ni rappel de celui
 * reçu. Les appels de la home partent en parallèle : une réponse arrivée après
 * une connexion remettait l'ancien identifiant à la place du nouveau, et
 * l'utilisateur se retrouvait déconnecté.
 *
 * Réservé aux actions qui n'écrivent pas en session : toutes les écritures
 * vivent dans `UserManager` (connexion, bascules, déconnexion), exclu par
 * `eligible()`, et la reconnexion « se souvenir de moi » (#544) a lieu dans le
 * bootstrap, avant : `start()` enregistre et ferme alors la session ouverte.
 */
final class ReadOnlySession
{
    /**
     * L'action peut-elle lire la session sans la verrouiller ?
     *
     * @param string $level niveau d'accès de l'action (rest/access.php)
     */
    public static function eligible(string $method, string $class_name, string $level): bool
    {
        return $method === 'GET' && $level === 'public' && $class_name !== 'usermanager';
    }

    public static function start(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        $id = $_COOKIE[session_name()] ?? '';
        if (session_status() === PHP_SESSION_ACTIVE) {
            // ouverte par la reconnexion automatique : ce qu'elle a posé est
            // gardé, et son cookie est déjà dans la réponse
            $id = session_id();
            session_write_close();
        }
        // plus aucun cookie de session à partir d'ici : l'identifiant reçu est
        // donc donné à PHP explicitement
        ini_set('session.use_cookies', '0');
        $data = array();
        if (is_string($id) && preg_match('/^[a-zA-Z0-9,-]{1,256}$/', $id)) {
            session_id($id);
            if (@session_start(['read_and_close' => true])) {
                $data = $_SESSION ?? array();
            }
        }
        // les données sont resservies sérialisées par nous : le format du
        // fichier de session n'est jamais réécrit (écritures ignorées)
        ini_set('session.serialize_handler', 'php_serialize');
        session_set_save_handler(new ReadOnlySessionHandler(serialize($data)), false);
    }
}

/**
 * Ressert une session déjà lue, sans fichier ni verrou ; n'écrit rien.
 */
final class ReadOnlySessionHandler implements SessionHandlerInterface
{
    public function __construct(private readonly string $payload)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string
    {
        return $this->payload;
    }

    public function write(string $id, string $data): bool
    {
        return true;
    }

    public function destroy(string $id): bool
    {
        return true;
    }

    public function gc(int $max_lifetime): int
    {
        return 0;
    }
}
