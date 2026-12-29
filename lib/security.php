<?php
require_once __DIR__ . '/session.php';

function qna_ensure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (headers_sent()) {
        return;
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.lazy_write', '0');

    $pdo = null;
    try {
        $pdo = db();
        // Only use the shared handler when the table has been created.
        $pdo->query('SELECT 1 FROM php_sessions LIMIT 0');
    } catch (Throwable $e) {
        $pdo = null;
    }

    if ($pdo instanceof PDO) {
        session_set_save_handler(new QnaDbSessionHandler($pdo), true);
    }

    session_start();
}

function qna_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function qna_csrf_token(): string
{
    qna_ensure_session();

    if (empty($_SESSION['qna_csrf'])) {
        $_SESSION['qna_csrf'] = bin2hex(random_bytes(32));
    }

    return (string)$_SESSION['qna_csrf'];
}

function qna_csrf_is_valid($candidate): bool
{
    qna_ensure_session();

    $expected = $_SESSION['qna_csrf'] ?? null;
    return is_string($expected)
        && is_string($candidate)
        && $expected !== ''
        && hash_equals($expected, $candidate);
}
