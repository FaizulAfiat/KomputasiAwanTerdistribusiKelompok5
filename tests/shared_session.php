<?php
// Integration test: PHP session data is stored in the shared PostgreSQL table.

require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/security.php';

function checkSession(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = db();
$pdo->beginTransaction();

try {
    $pdo->exec(
        'CREATE TEMP TABLE php_sessions (
            id VARCHAR(128) PRIMARY KEY,
            data TEXT NOT NULL,
            last_activity INT NOT NULL
        )'
    );

    $marker = 'SESSCHECK_' . bin2hex(random_bytes(6));

    $_SESSION = [];
    qna_ensure_session();
    $_SESSION['qna_probe'] = $marker;
    $sessionId = session_id();
    session_write_close();

    checkSession($sessionId !== '', 'Session ID should be generated');
    $stmt = $pdo->prepare('SELECT data FROM php_sessions WHERE id = :id');
    $stmt->execute(['id' => $sessionId]);
    $stored = $stmt->fetchColumn();
    checkSession($stored !== false, 'Session row should be stored in php_sessions');
    $decoded = base64_decode((string)$stored, true);
    checkSession($decoded !== false && str_contains($decoded, $marker), 'Stored session should contain the probe');

    // Simulate a new request arriving at another server with the same session cookie.
    $_SESSION = [];
    session_id($sessionId);
    qna_ensure_session();
    checkSession(($_SESSION['qna_probe'] ?? null) === $marker, 'Session data should be readable on the next request');
    session_write_close();

    echo "PASS: PHP session is shared through PostgreSQL\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . "\n");
    $exitCode = 1;
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

if (isset($exitCode)) {
    exit($exitCode);
}
