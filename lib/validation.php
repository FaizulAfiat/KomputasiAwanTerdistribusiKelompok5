<?php
function qna_text_length(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

function validate_question_input(array $input): array
{
    $name = trim((string)($input['nama'] ?? ''));
    $email = trim((string)($input['email'] ?? ''));
    $topic = trim((string)($input['topik'] ?? ''));
    $question = trim((string)($input['isi_pertanyaan'] ?? ''));
    $allowedTopics = ['Portofolio & Desain', 'Karir & Magang', 'Kuliah & Skripsi'];
    $errors = [];

    if ($name === '') {
        $errors[] = 'Nama wajib diisi.';
    } elseif (qna_text_length($name) > 100) {
        $errors[] = 'Nama maksimal 100 karakter.';
    }

    if ($email !== '' && (qna_text_length($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        $errors[] = 'Format email tidak valid.';
    }

    if (!in_array($topic, $allowedTopics, true)) {
        $errors[] = 'Pilih topik pertanyaan yang tersedia.';
    }

    $questionLength = qna_text_length($question);
    if ($questionLength < 10) {
        $errors[] = 'Pertanyaan minimal 10 karakter.';
    } elseif ($questionLength > 500) {
        $errors[] = 'Pertanyaan maksimal 500 karakter.';
    }

    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'data' => [
            'nama' => $name,
            'email' => $email === '' ? null : $email,
            'topik' => $topic,
            'isi' => $question,
        ],
    ];
}

function validate_answer_input(array $input): array
{
    $isi = trim((string)($input['isi'] ?? ''));
    $errors = [];
    $len = qna_text_length($isi);

    if ($isi === '') {
        $errors[] = 'Isi jawaban tidak boleh kosong.';
    } elseif ($len < 3) {
        $errors[] = 'Isi jawaban minimal 3 karakter.';
    } elseif ($len > 5000) {
        $errors[] = 'Isi jawaban terlalu panjang (maksimal 5000 karakter).';
    }

    return [
        'valid' => $errors === [],
        'errors' => $errors,
        'data' => [
            'isi' => $isi,
        ],
    ];
}
