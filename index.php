<?php
if (is_file(__DIR__ . '/../qna.php')) {
    header('Location: ../qna.php');
    exit;
}

header('Location: daftar-pertanyaan.php');
exit;
