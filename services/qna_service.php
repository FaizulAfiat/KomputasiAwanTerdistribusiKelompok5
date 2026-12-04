<?php
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/validation.php';

/**
 * Muat identitas anggota, sesi, token CSRF, dan koneksi PDO bersama.
 */
function qna_bootstrap(): array
{
    $identityCandidates = [
        __DIR__ . '/../../identity.php',
        __DIR__ . '/../identity.php',
    ];
    foreach ($identityCandidates as $identityPath) {
        if (is_file($identityPath)) {
            require_once $identityPath;
            break;
        }
    }

    if (!defined('MEMBER_ROUTE')) {
        define('MEMBER_ROUTE', 'm0');
    }
    if (!defined('MEMBER_NAMA')) {
        define('MEMBER_NAMA', 'Pemilik Laman');
    }
    if (!defined('MEMBER_NIM')) {
        define('MEMBER_NIM', '-');
    }

    qna_ensure_session();
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
    if (!isset($_SESSION['qna_voted']) || !is_array($_SESSION['qna_voted'])) {
        $_SESSION['qna_voted'] = [];
    }

    $siteId = (string)MEMBER_ROUTE;
    $ownerSessionKey = 'qna_owner_verified_' . $siteId;
    $pdo = null;
    $dbError = null;

    try {
        $pdo = db();
    } catch (Throwable $e) {
        error_log('Q&A DB connection failed: ' . $e->getMessage());
        $dbError = 'Koneksi ke database saat ini tidak tersedia. Periksa konfigurasi database lokal.';
    }

    return [
        'site_id' => $siteId,
        'member_nama' => (string)MEMBER_NAMA,
        'member_nim' => (string)MEMBER_NIM,
        'csrf_token' => qna_csrf_token(),
        'owner_session_key' => $ownerSessionKey,
        'is_owner' => !empty($_SESSION[$ownerSessionKey]),
        'pdo' => $pdo,
        'db_error' => $dbError,
    ];
}

function qna_is_ajax_request(): bool
{
    $xrw = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
    return $xrw === 'xmlhttprequest' || strpos($accept, 'application/json') !== false;
}

function qna_set_flash(string $channel, string $message, string $type = 'info'): void
{
    $_SESSION[$channel] = [
        'message' => $message,
        'type' => $type,
    ];
}

function qna_consume_flash(string $channel): ?array
{
    if (empty($_SESSION[$channel]) || !is_array($_SESSION[$channel])) {
        return null;
    }
    $flash = [
        'message' => (string)($_SESSION[$channel]['message'] ?? ''),
        'type' => (string)($_SESSION[$channel]['type'] ?? 'info'),
    ];
    unset($_SESSION[$channel]);
    return $flash['message'] !== '' ? $flash : null;
}

function qna_format_tanggal($value): string
{
    if (!$value) {
        return 'Waktu tidak tersedia';
    }
    try {
        return (new DateTime((string)$value))->format('d M Y · H:i');
    } catch (Throwable $e) {
        return (string)$value;
    }
}

function qna_build_list_url(string $baseUrl, int $page, string $sort = 'terbaru', string $search = ''): string
{
    $params = ['halaman' => $page, 'urut' => $sort];
    if ($search !== '') {
        $params['cari'] = $search;
    }
    return $baseUrl . '?' . http_build_query($params);
}

/**
 * Tangani POST upvote atomik (mendukung AJAX JSON maupun form submit biasa).
 */
function qna_handle_upvote(array $ctx, string $redirectUrl, string $flashChannel = 'qna_list_flash'): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST['aksi'] ?? '') !== 'upvote') {
        return;
    }

    $isAjax = qna_is_ajax_request();
    $token = (string)($_POST['csrf_token'] ?? '');
    $idPertanyaan = filter_var($_POST['id_pertanyaan'] ?? null, FILTER_VALIDATE_INT);
    $status = 200;
    $payload = ['success' => false, 'message' => ''];

    if (!qna_csrf_is_valid($token)) {
        $status = 403;
        $payload['message'] = 'Permintaan tidak valid. Muat ulang halaman lalu coba lagi.';
        qna_set_flash($flashChannel, $payload['message'], 'error');
    } elseif (!$idPertanyaan || $idPertanyaan < 1) {
        $status = 400;
        $payload['message'] = 'Pertanyaan tidak valid.';
        qna_set_flash($flashChannel, $payload['message'], 'error');
    } elseif (in_array($idPertanyaan, $_SESSION['qna_voted'], true)) {
        $status = 409;
        $payload['message'] = 'Kamu sudah memberikan upvote untuk pertanyaan ini dari sesi browser ini.';
        qna_set_flash($flashChannel, $payload['message'], 'error');
    } elseif (!$ctx['pdo']) {
        $status = 503;
        $payload['message'] = 'Koneksi database belum tersedia.';
        qna_set_flash($flashChannel, $payload['message'], 'error');
    } else {
        try {
            $voteStmt = $ctx['pdo']->prepare(
                'UPDATE pertanyaan
                 SET upvote = COALESCE(upvote, 0) + 1
                 WHERE id = :id AND site_id = :site_id AND disembunyikan = FALSE
                 RETURNING upvote'
            );
            $voteStmt->execute(['id' => $idPertanyaan, 'site_id' => $ctx['site_id']]);
            $newUpvote = $voteStmt->fetchColumn();

            if ($newUpvote !== false) {
                $_SESSION['qna_voted'][] = $idPertanyaan;
                $payload = [
                    'success' => true,
                    'upvote' => (int)$newUpvote,
                    'message' => 'Upvote berhasil ditambahkan. Terima kasih sudah mendukung pertanyaan ini!',
                ];
                qna_set_flash($flashChannel, $payload['message'], 'success');
            } else {
                $status = 404;
                $payload['message'] = 'Pertanyaan tidak ditemukan atau sudah tidak tersedia.';
                qna_set_flash($flashChannel, $payload['message'], 'error');
            }
        } catch (Throwable $e) {
            error_log('Q&A upvote failed: ' . $e->getMessage());
            $status = 500;
            $payload['message'] = 'Gagal menyimpan upvote.';
            qna_set_flash($flashChannel, $payload['message'], 'error');
        }
    }

    if ($isAjax) {
        unset($_SESSION[$flashChannel]);
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }

    header('Location: ' . $redirectUrl);
    exit;
}

/**
 * Ambil daftar pertanyaan publik untuk site_id saat ini beserta jumlah jawaban.
 */
function qna_list_questions(array $ctx, array $query, int $perHalaman = 5): array
{
    $halaman = filter_var($query['halaman'] ?? 1, FILTER_VALIDATE_INT);
    $halaman = (!$halaman || $halaman < 1) ? 1 : (int)$halaman;
    $sort = (($query['urut'] ?? 'terbaru') === 'upvote') ? 'upvote' : 'terbaru';
    $cari = trim((string)($query['cari'] ?? ''));

    $result = [
        'items' => [],
        'total_data' => 0,
        'total_upvote' => 0,
        'total_halaman' => 1,
        'halaman' => $halaman,
        'per_halaman' => $perHalaman,
        'sort' => $sort,
        'cari' => $cari,
        'error' => !$ctx['pdo'],
    ];

    if (!$ctx['pdo']) {
        return $result;
    }

    try {
        $pdo = $ctx['pdo'];
        $where = 'WHERE p.site_id = :site_id AND p.disembunyikan = FALSE';
        $params = ['site_id' => $ctx['site_id']];

        if ($cari !== '') {
            $where .= ' AND (p.isi ILIKE :cari_isi OR p.nama ILIKE :cari_nama OR p.topik ILIKE :cari_topik)';
            $params['cari_isi'] = '%' . $cari . '%';
            $params['cari_nama'] = '%' . $cari . '%';
            $params['cari_topik'] = '%' . $cari . '%';
        }

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM pertanyaan p $where");
        $countStmt->execute($params);
        $totalData = (int)$countStmt->fetchColumn();

        $sumStmt = $pdo->prepare("SELECT COALESCE(SUM(p.upvote), 0) FROM pertanyaan p $where");
        $sumStmt->execute($params);
        $totalUpvote = (int)$sumStmt->fetchColumn();

        $totalHalaman = max(1, (int)ceil($totalData / $perHalaman));
        $halaman = min($halaman, $totalHalaman);
        $offset = ($halaman - 1) * $perHalaman;
        $orderBy = $sort === 'upvote'
            ? 'p.upvote DESC, p.created_at DESC, p.id DESC'
            : 'p.created_at DESC, p.id DESC';

        $sql = "SELECT p.id, p.route_id, p.nama, p.topik, p.isi, p.upvote, p.created_at,
                       a.nama AS nama_server,
                       (SELECT COUNT(*) FROM jawaban j WHERE j.pertanyaan_id = p.id AND j.site_id = p.site_id) AS jumlah_jawaban
                FROM pertanyaan p
                JOIN anggota a ON a.route_id = p.route_id
                $where
                ORDER BY $orderBy
                LIMIT :batas OFFSET :offset";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(':batas', $perHalaman, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$item) {
            $item['already_voted'] = in_array((int)$item['id'], $_SESSION['qna_voted'], true);
            $item['jumlah_jawaban'] = (int)($item['jumlah_jawaban'] ?? 0);
        }
        unset($item);

        $result['items'] = $items;
        $result['total_data'] = $totalData;
        $result['total_upvote'] = $totalUpvote;
        $result['total_halaman'] = $totalHalaman;
        $result['halaman'] = $halaman;
    } catch (Throwable $e) {
        error_log('Q&A list_questions failed: ' . $e->getMessage());
        $result['error'] = true;
    }

    return $result;
}

/**
 * Tangani POST pengajuan pertanyaan baru dan redirect ke tujuan UI pemanggil.
 */
function qna_handle_question_submit(array $ctx, string $successUrl, string $errorUrl, string $flashChannel = 'qna_form_flash'): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit('Metode permintaan tidak diizinkan.');
    }

    if (!qna_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        qna_set_flash($flashChannel, 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.', 'error');
        header('Location: ' . $errorUrl);
        exit;
    }

    $validation = validate_question_input($_POST);
    if (!$validation['valid']) {
        qna_set_flash($flashChannel, implode(' ', $validation['errors']), 'error');
        header('Location: ' . $errorUrl);
        exit;
    }

    if (!$ctx['pdo']) {
        qna_set_flash($flashChannel, 'Pertanyaan belum dapat disimpan. Periksa koneksi database lalu coba lagi.', 'error');
        header('Location: ' . $errorUrl);
        exit;
    }

    try {
        $stmt = $ctx['pdo']->prepare(
            'INSERT INTO pertanyaan (route_id, site_id, nama, email, topik, isi)
             VALUES (:route_id, :site_id, :nama, :email, :topik, :isi)'
        );
        $stmt->execute([
            ':route_id' => $ctx['site_id'],
            ':site_id' => $ctx['site_id'],
            ':nama' => $validation['data']['nama'],
            ':email' => $validation['data']['email'],
            ':topik' => $validation['data']['topik'],
            ':isi' => $validation['data']['isi'],
        ]);

        header('Location: ' . $successUrl);
        exit;
    } catch (Throwable $e) {
        error_log('Q&A question submission failed: ' . $e->getMessage());
        qna_set_flash($flashChannel, 'Pertanyaan belum dapat disimpan. Periksa koneksi database lalu coba lagi.', 'error');
        header('Location: ' . $errorUrl);
        exit;
    }
}

/**
 * Tangani POST di halaman detail/jawab: mode pemilik, moderasi, dan kirim jawaban.
 */
function qna_handle_detail_post(array &$ctx, string $basePageUrl, string $flashChannel = 'qna_jawab_flash'): ?array
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return null;
    }

    $action = (string)($_POST['action'] ?? 'jawab');
    $pertanyaanId = isset($_POST['pertanyaan_id']) ? (int)$_POST['pertanyaan_id'] : 0;
    $isAjax = qna_is_ajax_request();
    $redirectBase = $pertanyaanId > 0 ? "{$basePageUrl}?id={$pertanyaanId}" : $basePageUrl;

    if (!qna_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $msg = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8', true, 403);
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        return ['message' => $msg, 'type' => 'error'];
    }

    if ($action === 'owner_login') {
        $candidateKey = (string)($_POST['mod_key'] ?? '');
        $configuredKey = defined('MEMBER_MOD_KEY') ? (string)MEMBER_MOD_KEY : '';
        if ($configuredKey === '') {
            qna_set_flash($flashChannel, 'Kunci moderasi (MEMBER_MOD_KEY) belum diatur di identity.php.', 'error');
        } elseif ($candidateKey !== '' && hash_equals($configuredKey, $candidateKey)) {
            $_SESSION[$ctx['owner_session_key']] = true;
            $ctx['is_owner'] = true;
            qna_set_flash($flashChannel, 'Mode Pemilik aktif. Anda sekarang dapat menyembunyikan atau memulihkan pertanyaan.', 'success');
        } else {
            qna_set_flash($flashChannel, 'Kunci moderasi tidak sesuai.', 'error');
        }
        header('Location: ' . $redirectBase);
        exit;
    }

    if ($action === 'owner_logout') {
        unset($_SESSION[$ctx['owner_session_key']]);
        $ctx['is_owner'] = false;
        qna_set_flash($flashChannel, 'Mode Pemilik telah dikunci kembali.', 'info');
        header('Location: ' . $redirectBase);
        exit;
    }

    if (!$ctx['pdo']) {
        $msg = 'Koneksi database tidak tersedia.';
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8', true, 503);
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        return ['message' => $msg, 'type' => 'error'];
    }

    if ($pertanyaanId <= 0) {
        $msg = 'ID Pertanyaan tidak valid.';
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8', true, 400);
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        return ['message' => $msg, 'type' => 'error'];
    }

    $stmtCek = $ctx['pdo']->prepare('SELECT id, disembunyikan FROM pertanyaan WHERE id = :id AND site_id = :site_id');
    $stmtCek->execute([':id' => $pertanyaanId, ':site_id' => $ctx['site_id']]);
    if (!$stmtCek->fetch()) {
        $msg = 'Pertanyaan tidak ditemukan atau sudah dihapus.';
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8', true, 404);
            echo json_encode(['success' => false, 'error' => $msg]);
            exit;
        }
        return ['message' => $msg, 'type' => 'error'];
    }

    if ($action === 'moderasi') {
        if (!$ctx['is_owner']) {
            $msg = 'Akses ditolak. Aktifkan Mode Pemilik terlebih dahulu untuk melakukan moderasi.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8', true, 403);
                echo json_encode(['success' => false, 'error' => $msg]);
                exit;
            }
            return ['message' => $msg, 'type' => 'error'];
        }

        try {
            $stmtMod = $ctx['pdo']->prepare(
                'UPDATE pertanyaan SET disembunyikan = NOT disembunyikan WHERE id = :id AND site_id = :site_id RETURNING disembunyikan'
            );
            $stmtMod->execute([':id' => $pertanyaanId, ':site_id' => $ctx['site_id']]);
            $statusBaru = (bool)$stmtMod->fetchColumn();
            $msg = $statusBaru
                ? 'Pertanyaan berhasil disembunyikan (moderasi aktif).'
                : 'Pertanyaan berhasil dipulihkan (tampil kembali ke publik).';

            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'message' => $msg, 'disembunyikan' => $statusBaru]);
                exit;
            }

            qna_set_flash($flashChannel, $msg, $statusBaru ? 'warning' : 'success');
            header('Location: ' . $redirectBase);
            exit;
        } catch (Throwable $e) {
            error_log('Q&A moderation failed: ' . $e->getMessage());
            $msg = 'Gagal melakukan moderasi. Silakan coba lagi.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8', true, 500);
                echo json_encode(['success' => false, 'error' => $msg]);
                exit;
            }
            return ['message' => $msg, 'type' => 'error'];
        }
    }

    if ($action === 'jawab') {
        $validation = validate_answer_input($_POST);
        if (!$validation['valid']) {
            $msg = implode(' ', $validation['errors']);
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8', true, 400);
                echo json_encode(['success' => false, 'error' => $msg]);
                exit;
            }
            return ['message' => $msg, 'type' => 'error'];
        }

        try {
            $stmtIns = $ctx['pdo']->prepare(
                'INSERT INTO jawaban (pertanyaan_id, site_id, route_id, isi, created_at)
                 VALUES (:pertanyaan_id, :site_id, :route_id, :isi, CURRENT_TIMESTAMP)'
            );
            $stmtIns->execute([
                ':pertanyaan_id' => $pertanyaanId,
                ':site_id' => $ctx['site_id'],
                ':route_id' => $ctx['site_id'],
                ':isi' => $validation['data']['isi'],
            ]);

            $msg = 'Jawaban berhasil dikirim dan tersimpan di database PostgreSQL!';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'message' => $msg]);
                exit;
            }

            qna_set_flash($flashChannel, $msg, 'success');
            header('Location: ' . $redirectBase . '&status=sukses#jawaban-terbaru');
            exit;
        } catch (Throwable $e) {
            error_log('Q&A answer submission failed: ' . $e->getMessage());
            $msg = 'Gagal menyimpan jawaban. Periksa koneksi database lalu coba lagi.';
            if ($isAjax) {
                header('Content-Type: application/json; charset=utf-8', true, 500);
                echo json_encode(['success' => false, 'error' => $msg]);
                exit;
            }
            return ['message' => $msg, 'type' => 'error'];
        }
    }

    return null;
}

/**
 * Ambil detail pertanyaan + daftar jawaban, atau daftar pertanyaan terbaru jika id <= 0.
 */
function qna_get_question_detail(array $ctx, int $pertanyaanId): array
{
    $data = [
        'pertanyaan' => null,
        'daftar_jawaban' => [],
        'semua_pertanyaan' => [],
        'error' => false,
    ];

    if (!$ctx['pdo']) {
        $data['error'] = true;
        return $data;
    }

    try {
        $pdo = $ctx['pdo'];
        if ($pertanyaanId > 0) {
            $stmtP = $pdo->prepare(
                'SELECT p.*, a.nama AS nama_anggota, a.nim AS nim_anggota
                 FROM pertanyaan p
                 LEFT JOIN anggota a ON p.route_id = a.route_id
                 WHERE p.id = :id AND p.site_id = :site_id'
            );
            $stmtP->execute([':id' => $pertanyaanId, ':site_id' => $ctx['site_id']]);
            $pertanyaan = $stmtP->fetch();

            if ($pertanyaan) {
                $data['pertanyaan'] = $pertanyaan;
                $stmtJ = $pdo->prepare(
                    'SELECT j.*, a.nama AS nama_penjawab, a.nim AS nim_penjawab
                     FROM jawaban j
                     LEFT JOIN anggota a ON j.route_id = a.route_id
                     WHERE j.pertanyaan_id = :id AND j.site_id = :site_id
                     ORDER BY j.created_at ASC'
                );
                $stmtJ->execute([':id' => $pertanyaanId, ':site_id' => $ctx['site_id']]);
                $data['daftar_jawaban'] = $stmtJ->fetchAll();
            }
        } else {
            $stmtList = $pdo->prepare(
                'SELECT p.*, a.nama AS nama_anggota,
                        (SELECT COUNT(*) FROM jawaban WHERE pertanyaan_id = p.id AND site_id = :site_id_j) AS jumlah_jawaban
                 FROM pertanyaan p
                 LEFT JOIN anggota a ON p.route_id = a.route_id
                 WHERE p.site_id = :site_id_p
                 ORDER BY p.created_at DESC
                 LIMIT 30'
            );
            $stmtList->execute([':site_id_j' => $ctx['site_id'], ':site_id_p' => $ctx['site_id']]);
            $data['semua_pertanyaan'] = $stmtList->fetchAll();
        }
    } catch (Throwable $e) {
        error_log('Q&A get_question_detail failed: ' . $e->getMessage());
        $data['error'] = true;
    }

    return $data;
}
