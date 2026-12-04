<?php
$validationFile = __DIR__ . '/../lib/validation.php';
$securityFile = __DIR__ . '/../lib/security.php';
if (!is_file($validationFile) || !is_file($securityFile)) {
    fwrite(STDERR, "FAIL: question validation and CSRF helpers are not implemented\n");
    exit(1);
}
require_once $validationFile;
require_once $securityFile;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function runInputSecurityTests(): void
{
    $valid = validate_question_input([
        'nama' => '  Andi  ',
        'email' => 'andi@example.test',
        'topik' => 'Kuliah & Skripsi',
        'isi_pertanyaan' => '  Bagaimana memulai proyek ini?  ',
    ]);
    check($valid['valid'], 'valid question input should be accepted');
    check($valid['data']['nama'] === 'Andi', 'name should be trimmed');
    check($valid['data']['isi'] === 'Bagaimana memulai proyek ini?', 'question should be trimmed but not HTML-escaped before storage');

    $invalid = validate_question_input([
        'nama' => '',
        'email' => 'not-an-email',
        'topik' => 'Forged topic',
        'isi_pertanyaan' => 'short',
    ]);
    check(!$invalid['valid'], 'invalid question input should be rejected');
    check(count($invalid['errors']) >= 3, 'validation should report field errors');

    $_SESSION = [];
    $token = qna_csrf_token();
    check(qna_csrf_is_valid($token), 'issued CSRF token should validate');
    check(!qna_csrf_is_valid('wrong-token'), 'wrong CSRF token should be rejected');
    check(!qna_csrf_is_valid(''), 'empty CSRF token should be rejected');

    echo "PASS: question validation and CSRF checks\n";
}

runInputSecurityTests();
