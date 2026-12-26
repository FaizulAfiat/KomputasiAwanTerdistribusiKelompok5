<?php
if (is_file(__DIR__ . '/../qna.php')) {
    header('Location: ../qna.php');
    exit;
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Folder app/ hanya berisi backend Q&A. Buat frontend Q&A (misalnya qna.php) di folder personal/ lalu akses dari sana.';
