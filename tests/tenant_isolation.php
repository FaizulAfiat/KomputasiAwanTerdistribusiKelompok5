<?php
// Integration test: a site's public Q&A list must not reveal another site's questions.

require_once __DIR__ . '/../services/qna_service.php';
require_once __DIR__ . '/../../identity.php';

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = db();
$pdo->beginTransaction();

try {
    // Temporary tables keep this integration test isolated from real project data
    // and let it run even before the administrator applies the schema migration.
    $pdo->exec(
        'CREATE TEMP TABLE anggota (
            route_id VARCHAR(10) PRIMARY KEY,
            nim VARCHAR(15) NOT NULL,
            nama VARCHAR(100) NOT NULL
        )'
    );
    $pdo->exec(
        'CREATE TEMP TABLE pertanyaan (
            id SERIAL PRIMARY KEY,
            route_id VARCHAR(10) NOT NULL,
            site_id VARCHAR(10) NOT NULL,
            nama VARCHAR(100) NOT NULL,
            email VARCHAR(254),
            topik VARCHAR(60) NOT NULL DEFAULT \'Umum\',
            isi TEXT NOT NULL,
            upvote INT NOT NULL DEFAULT 0,
            disembunyikan BOOLEAN NOT NULL DEFAULT FALSE,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec(
        'CREATE TEMP TABLE jawaban (
            id SERIAL PRIMARY KEY,
            pertanyaan_id INT NOT NULL,
            site_id VARCHAR(10) NOT NULL,
            route_id VARCHAR(10) NOT NULL,
            isi TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
        )'
    );
    $pdo->exec("INSERT INTO anggota (route_id, nim, nama) VALUES ('m0', 'test0', 'Test m0'), ('m1', 'test1', 'Test m1')");

    $marker = 'TENANTCHECK_' . bin2hex(random_bytes(6));
    $insert = $pdo->prepare(
        'INSERT INTO pertanyaan (route_id, site_id, nama, isi)
         VALUES (:route_id, :site_id, :nama, :isi)'
    );
    $insert->execute([
        'route_id' => 'm0',
        'site_id' => 'm0',
        'nama' => 'Tenant test m0',
        'isi' => $marker . '_M0',
    ]);
    $insert->execute([
        'route_id' => 'm1',
        'site_id' => 'm1',
        'nama' => 'Tenant test m1',
        'isi' => $marker . '_M1',
    ]);

    $_SESSION = ['qna_voted' => []];
    $ctx = ['pdo' => $pdo, 'site_id' => MEMBER_ROUTE];
    $list = qna_list_questions($ctx, ['cari' => $marker, 'halaman' => 1, 'urut' => 'terbaru'], 10);

    assertTrue(!$list['error'], 'Question list query failed');
    $contents = array_column($list['items'], 'isi');
    assertTrue(in_array($marker . '_M0', $contents, true), 'Current site question is missing from the list');
    assertTrue(!in_array($marker . '_M1', $contents, true), 'Another site question leaked into the list');

    echo "PASS: public question list is isolated by site_id\n";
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
