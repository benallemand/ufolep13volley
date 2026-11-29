<?php
/**
 * E2E test helper (#526) — formulaire de contact.
 *
 * - `?action=last` : le dernier message du formulaire envoyé par une adresse
 *   de test (@e2e526.test), avec son Reply-To ;
 * - `?action=teardown` : supprime ces messages.
 *
 * SECURITY: ne doit jamais être déployé en production.
 */
$isLocalhost = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$isTestEnv   = getenv('APP_ENV') === 'test';
if (!$isLocalhost && !$isTestEnv) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../../classes/SqlManager.php';

$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->load();

header('Content-Type: application/json');

const TEST_DOMAIN = '%@e2e526.test';

try {
    $sql = new SqlManager();
    $action = $_GET['action'] ?? 'last';
    if ($action === 'teardown') {
        $sql->execute("DELETE FROM emails WHERE subject LIKE '[contact]%' AND reply_to LIKE ?",
            [['type' => 's', 'value' => TEST_DOMAIN]]);
        echo json_encode(['success' => true]);
        exit;
    }
    $rows = $sql->execute(
        "SELECT id, to_email, reply_to, subject, body, sending_status FROM emails
         WHERE subject LIKE '[contact]%' AND reply_to LIKE ? ORDER BY id DESC LIMIT 1",
        [['type' => 's', 'value' => TEST_DOMAIN]]);
    echo json_encode(['success' => true, 'email' => $rows[0] ?? null]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
