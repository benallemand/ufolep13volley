<?php
require_once __DIR__ . '/SqlManager.php';

/**
 * « Se souvenir de moi » à la connexion (issue #544).
 *
 * La session PHP reste courte : cookie de session effacé à la fermeture du
 * navigateur, fichiers de session dans le /tmp d'OVH, nettoyé quand
 * l'hébergeur le décide. Si l'utilisateur coche la case, un second cookie
 * (`ufolep_remember`, 30 jours, HttpOnly, SameSite=Lax, Secure en HTTPS) porte
 * « sélecteur:secret » ; la base (`remember_tokens`) ne garde que le hachage
 * SHA-256 du secret. Quand la session a disparu, `bootstrap.php` appelle
 * `restore_session()`, qui rouvre la session avec les rôles du compte.
 *
 * Le secret n'est PAS renouvelé à chaque usage : au retour sur le site, le
 * front lance plusieurs requêtes en parallèle avec le même cookie, et la
 * deuxième présenterait un secret déjà remplacé. Seule l'échéance glisse
 * (30 jours après le dernier retour). Un secret de 256 bits, haché en base,
 * ne se devine pas.
 *
 * Jetons supprimés : à la déconnexion (celui de l'appareil), au changement ou
 * à la réinitialisation du mot de passe (tous ceux du compte), avec le compte
 * (clé étrangère), et à l'échéance.
 */
class RememberMe
{
    public const COOKIE = 'ufolep_remember';
    public const DAYS = 30;

    private SqlManager $sql;
    /** @var callable(string, int): void valeur, échéance (timestamp) ; '' et 0 = effacer */
    private $send_cookie;

    public function __construct(?callable $send_cookie = null)
    {
        $this->sql = new SqlManager();
        $this->send_cookie = $send_cookie ?? array(self::class, 'set_cookie');
    }

    public static function set_cookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $value, array(
            'expires' => $value === '' ? time() - 3600 : $expires,
            'path' => (function_exists('ufolep_base_path') ? ufolep_base_path() : '') . '/',
            'secure' => function_exists('ufolep_is_https') && ufolep_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ));
    }

    /**
     * Rouvre la session d'un utilisateur reconnu par son cookie, si elle a
     * disparu. Appelé par bootstrap.php ; ne lève jamais : au pire, on reste
     * déconnecté.
     */
    public static function restore_session(): void
    {
        if (empty($_COOKIE[self::COOKIE])) {
            return;
        }
        try {
            require_once __DIR__ . '/UserManager.php';
            if (UserManager::is_connected()) {
                return;
            }
            $user_id = (new self())->consume($_COOKIE[self::COOKIE]);
            if ($user_id !== null) {
                (new UserManager())->open_remembered_session($user_id);
            }
        } catch (Throwable $e) {
            error_log('RememberMe : ' . $e->getMessage());
        }
    }

    /**
     * Nouveau jeton pour cet appareil.
     * @return string valeur du cookie
     * @throws Exception
     */
    public function issue(int $user_id): string
    {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $this->sql->execute(
            "INSERT INTO remember_tokens SET user_id = ?, selector = ?, validator_hash = ?,
                 expires_at = NOW() + INTERVAL " . self::DAYS . " DAY",
            array(
                array('type' => 'i', 'value' => $user_id),
                array('type' => 's', 'value' => $selector),
                array('type' => 's', 'value' => hash('sha256', $validator)),
            ));
        $this->sql->execute("DELETE FROM remember_tokens WHERE expires_at < NOW()");
        return $this->send("$selector:$validator");
    }

    /**
     * Compte reconnu par la valeur du cookie, ou null (cookie alors effacé).
     * Repousse l'échéance du jeton.
     * @throws Exception
     */
    public function consume(?string $cookie): ?int
    {
        $parsed = self::parse($cookie);
        if ($parsed === null) {
            $this->clear_cookie();
            return null;
        }
        [$selector, $validator] = $parsed;
        $rows = $this->sql->execute(
            "SELECT id, user_id, validator_hash, expires_at > NOW() AS is_valid
             FROM remember_tokens WHERE selector = ?",
            array(array('type' => 's', 'value' => $selector)));
        if (count($rows) === 0
            || !hash_equals($rows[0]['validator_hash'], hash('sha256', $validator))
            || (int)$rows[0]['is_valid'] !== 1) {
            if (count($rows) > 0 && (int)$rows[0]['is_valid'] !== 1) {
                $this->delete_by_id((int)$rows[0]['id']);
            }
            $this->clear_cookie();
            return null;
        }
        $this->sql->execute(
            "UPDATE remember_tokens SET last_used_at = NOW(), expires_at = NOW() + INTERVAL " . self::DAYS . " DAY
             WHERE id = ?",
            array(array('type' => 'i', 'value' => (int)$rows[0]['id'])));
        $this->send("$selector:$validator");
        return (int)$rows[0]['user_id'];
    }

    /**
     * Oublie cet appareil (déconnexion).
     * @throws Exception
     */
    public function forget(): void
    {
        $parsed = self::parse($_COOKIE[self::COOKIE] ?? null);
        if ($parsed !== null) {
            $this->sql->execute("DELETE FROM remember_tokens WHERE selector = ?",
                array(array('type' => 's', 'value' => $parsed[0])));
        }
        $this->clear_cookie();
    }

    /**
     * Oublie tous les appareils du compte (mot de passe changé).
     * @throws Exception
     */
    public function forget_all(int $user_id): void
    {
        $this->sql->execute("DELETE FROM remember_tokens WHERE user_id = ?",
            array(array('type' => 'i', 'value' => $user_id)));
    }

    public static function has_cookie(): bool
    {
        return !empty($_COOKIE[self::COOKIE]);
    }

    /** « sélecteur:secret » → [sélecteur, secret], null si mal formé. */
    private static function parse(?string $cookie): ?array
    {
        if ($cookie === null || preg_match('/^([0-9a-f]{24}):([0-9a-f]{64})$/', $cookie, $m) !== 1) {
            return null;
        }
        return array($m[1], $m[2]);
    }

    private function send(string $value): string
    {
        ($this->send_cookie)($value, time() + self::DAYS * 86400);
        $_COOKIE[self::COOKIE] = $value;
        return $value;
    }

    private function clear_cookie(): void
    {
        if (isset($_COOKIE[self::COOKIE])) {
            ($this->send_cookie)('', 0);
            unset($_COOKIE[self::COOKIE]);
        }
    }

    /** @throws Exception */
    private function delete_by_id(int $id): void
    {
        $this->sql->execute("DELETE FROM remember_tokens WHERE id = ?",
            array(array('type' => 'i', 'value' => $id)));
    }
}
