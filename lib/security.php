<?php
function qna_ensure_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
        session_start();
    }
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
