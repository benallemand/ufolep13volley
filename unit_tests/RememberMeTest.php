<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/UfolepTestCase.php';
require_once __DIR__ . '/../classes/RememberMe.php';
require_once __DIR__ . '/../classes/UserManager.php';

/**
 * #544 — « Se souvenir de moi » : jeton haché en base, cookie de 30 jours,
 * reconnexion automatique avec les rôles du compte.
 *
 * Les cookies envoyés sont capturés (pas d'en-têtes en CLI).
 */
class RememberMeTest extends UfolepTestCase
{
    private int $user_id;
    private ?int $id_club = null;
    /** @var array<int, array{0: string, 1: int}> */
    private array $sent = array();

    protected function setUp(): void
    {
        parent::setUp();
        $this->delete_test_data();
        $this->user_id = (int)$this->sql->execute(
            "INSERT INTO comptes_acces SET login = 'rm544', email = 'rm544@ufolep.test', password_hash = MD5('x')");
        $_COOKIE = array();
    }

    protected function tearDown(): void
    {
        $this->delete_test_data();
        $_COOKIE = array();
        parent::tearDown();
    }

    private function delete_test_data(): void
    {
        $this->sql->execute("DELETE FROM users_clubs WHERE user_id IN (SELECT id FROM comptes_acces WHERE email LIKE 'rm544%@ufolep.test')");
        $this->sql->execute("DELETE FROM comptes_acces WHERE email LIKE 'rm544%@ufolep.test'");
        $this->sql->execute("DELETE FROM clubs WHERE nom = 'rm544 club'");
    }

    private function remember(): RememberMe
    {
        return new RememberMe(function (string $value, int $expires) {
            $this->sent[] = array($value, $expires);
        });
    }

    private function tokens(?int $user_id = null): array
    {
        return $this->sql->execute("SELECT * FROM remember_tokens WHERE user_id = " . ($user_id ?? $this->user_id));
    }

    public function test_issue_stores_only_the_hash_of_the_secret()
    {
        $cookie = $this->remember()->issue($this->user_id);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{24}:[0-9a-f]{64}$/', $cookie);
        [$selector, $validator] = explode(':', $cookie);
        $tokens = $this->tokens();
        $this->assertCount(1, $tokens);
        $this->assertSame($selector, $tokens[0]['selector']);
        $this->assertSame(hash('sha256', $validator), $tokens[0]['validator_hash']);
        $this->assertStringNotContainsString($validator, json_encode($tokens[0]));
        $this->assertSame($cookie, $this->sent[0][0]);
        $this->assertEqualsWithDelta(time() + 30 * 86400, $this->sent[0][1], 5, 'cookie de 30 jours');
    }

    public function test_consume_recognizes_the_account_and_extends_the_token()
    {
        $cookie = $this->remember()->issue($this->user_id);
        $this->sql->execute("UPDATE remember_tokens SET expires_at = NOW() + INTERVAL 2 DAY WHERE user_id = $this->user_id");

        $this->assertSame($this->user_id, $this->remember()->consume($cookie));

        $token = $this->tokens()[0];
        $this->assertNotNull($token['last_used_at']);
        $days = (int)$this->sql->execute("SELECT DATEDIFF('{$token['expires_at']}', NOW()) AS d")[0]['d'];
        $this->assertSame(30, $days, "l'échéance glisse à 30 jours après le retour");
        $this->assertSame($cookie, end($this->sent)[0], 'même secret, cookie prolongé');
    }

    public function test_wrong_secret_is_refused_and_the_cookie_cleared()
    {
        $cookie = $this->remember()->issue($this->user_id);
        $forged = substr($cookie, 0, 25) . str_repeat('0', 64);
        $_COOKIE[RememberMe::COOKIE] = $forged;

        $this->assertNull($this->remember()->consume($forged));
        $this->assertSame(array('', 0), end($this->sent), 'cookie effacé');
        $this->assertCount(1, $this->tokens(), 'le vrai jeton reste valable');
    }

    public function test_expired_token_is_refused_and_deleted()
    {
        $cookie = $this->remember()->issue($this->user_id);
        $this->sql->execute("UPDATE remember_tokens SET expires_at = NOW() - INTERVAL 1 MINUTE WHERE user_id = $this->user_id");

        $this->assertNull($this->remember()->consume($cookie));
        $this->assertCount(0, $this->tokens());
    }

    public function test_malformed_cookie_is_refused()
    {
        $this->assertNull($this->remember()->consume("' OR 1=1 --"));
        $this->assertNull($this->remember()->consume(null));
    }

    public function test_forget_only_forgets_this_device()
    {
        $other = $this->remember()->issue($this->user_id);
        $this->remember()->issue($this->user_id); // cookie courant
        $this->remember()->forget();

        $this->assertCount(1, $this->tokens());
        $this->assertSame(explode(':', $other)[0], $this->tokens()[0]['selector']);
        $this->assertArrayNotHasKey(RememberMe::COOKIE, $_COOKIE);
    }

    public function test_forget_all_forgets_every_device_of_the_account()
    {
        $this->remember()->issue($this->user_id);
        $this->remember()->issue($this->user_id);
        $this->remember()->forget_all($this->user_id);
        $this->assertCount(0, $this->tokens());
    }

    public function test_tokens_are_deleted_with_the_account()
    {
        $this->remember()->issue($this->user_id);
        $this->sql->execute("DELETE FROM comptes_acces WHERE id = $this->user_id");
        $this->assertCount(0, $this->tokens());
    }

    public function test_remembered_session_gets_the_roles_of_the_account()
    {
        $this->id_club = (int)$this->sql->execute("INSERT INTO clubs SET nom = 'rm544 club'");
        $this->sql->execute("INSERT INTO users_clubs SET user_id = $this->user_id, club_id = $this->id_club");
        @session_start();
        $_SESSION = array();

        $this->assertTrue((new UserManager())->open_remembered_session($this->user_id));

        $this->assertSame($this->user_id, $_SESSION['id_user']);
        $this->assertSame('rm544', $_SESSION['login']);
        $this->assertTrue($_SESSION['is_club_leader']);
        $this->assertSame($this->id_club, $_SESSION['id_club']);
        $this->assertFalse($_SESSION['is_admin']);
    }

    public function test_unknown_account_opens_no_session()
    {
        @session_start();
        $_SESSION = array();
        $this->assertFalse((new UserManager())->open_remembered_session(-1));
        $this->assertArrayNotHasKey('id_user', $_SESSION);
    }
}
