# Aplikasi Tanya Jawab (Q&A) - Kelompok 05

Repo ini adalah **backend bersama** untuk Tugas Komputasi Awan dan Terdistribusi. Aplikasi yang dipilih adalah **Tanya Jawab (Q&A)**. Semua tampilan (frontend) berada di folder `personal/` masing-masing anggota, di luar repo ini.

Pertanyaan dan jawaban disimpan di database bersama; `site_id` menentukan ruang Q&A pemilik data, sedangkan `route_id` mencatat identitas server yang menerima data tersebut.

## Aplikasi yang dipilih

**Tanya Jawab (Q&A)**

| Fitur | Keterangan |
|---|---|
| Fungsi tulis | Form bertanya dan form menjawab |
| Fungsi baca | Daftar pertanyaan terbaru atau terpopuler beserta jawabannya |
| Fitur tambahan | Paginasi, pencarian, dan moderasi (menyembunyikan pertanyaan) |
| Upvote | Counter atomik: `UPDATE ... SET upvote = upvote + 1` |

## Anggota dan route

| Route | Nama | NIM |
|---|---|---|
| m0 (ketua) | Faizul 'Afiat | 103012400356 |
| m1 | Raynar Khalid Mahardika Sumarno | 103012430017 |
| m2 | Aryo Dwipa Maulana | 103012400081 |
| m3 | Zakiyah Nabilah Az Zahra | 103012430044 |
| m4 | Annisa Roslina Anwar | 103012430064 |

## Teknologi

- PHP 8.x (Apache, via XAMPP atau WAMP)
- PostgreSQL (akses lewat PDO dengan driver `pdo_pgsql`)
- HTML, CSS, dan JavaScript di sisi klien (disimpan di frontend masing-masing)

## Struktur folder

Repo ini (`app/`) hanya berisi backend:

```
personal/app/              <- hasil git clone repo kelompok (backend bersama)
├── index.php              <- redirect ke ../qna.php (frontend), atau 404 jika belum ada
├── services/
│   └── qna_service.php    <- service PHP bersama (query, CSRF, validasi, moderasi, upvote)
├── lib/
│   ├── db.php
│   ├── security.php
│   └── validation.php
├── partials/served_by.php
├── sql/schema.sql
├── tests/
│   ├── input_security.php
│   └── tenant_isolation.php
└── README.md
```

Frontend berada di folder `personal/` milik masing-masing anggota (tidak di-commit ke repo ini):

```
htdocs/personal/
├── index.php              <- personal page (individu)
├── qna.php                <- (frontend) UI daftar Q&A
├── qna-tanya.php          <- (frontend) UI form tanya
├── qna-jawab.php          <- (frontend) UI detail/jawab/moderasi
├── assets/                <- css, js, gambar (individu)
├── identity.php           <- identitas anggota (lokal, tidak di repo)
├── config/
│   ├── .htaccess          <- isi: Require all denied
│   └── db.php             <- kredensial database (lokal, tidak di repo)
└── app/                   <- backend bersama (repo ini)
```

Aturan struktur:
- Folder `app/` hanya berisi kode backend dari repo ini dan tidak diubah secara lokal. Perubahan dilakukan lewat commit ke repo.
- Setiap anggota membuat frontend Q&A sendiri di luar `app/` (`qna.php`, `qna-tanya.php`, `qna-jawab.php`) dengan memanggil `require_once __DIR__ . '/app/services/qna_service.php';` lalu memakai `qna_bootstrap()`, `qna_list_questions()`, `qna_handle_upvote()`, `qna_handle_question_submit()`, `qna_handle_detail_post()`, `qna_get_question_detail()`.
- `identity.php` dan `config/db.php` berada di luar `app/`, sehingga tidak ikut ter-commit.
- Semua tautan memakai path relatif (misalnya `qna.php` atau `app/services/...`).
- Jika `qna.php` belum ada, `app/index.php` menampilkan 404 dengan pesan agar frontend dibuat di `personal/`.

## Cara instalasi

### 1. Prasyarat

- XAMPP atau WAMP dengan PHP 8.x
- PostgreSQL (sudah termasuk pgAdmin)
- Git

Aktifkan ekstensi PostgreSQL di `php.ini` (hapus tanda `;` di depannya), lalu restart Apache:

```
extension=pdo_pgsql
extension=pgsql
```

MySQL pada XAMPP tidak perlu dinyalakan.

### 2. Buat struktur folder personal page

```
cd C:\xampp\htdocs
mkdir personal
cd personal
mkdir assets, config
```

### 3. Clone repo ke folder `app`

```
git clone https://github.com/<username>/<nama-repo>.git app
```

### 4. Buat database dan user

Masuk sebagai `postgres`:

```
psql -U postgres
```

Lalu jalankan (ganti `password_lokal` dengan password pilihan Anda):

```sql
CREATE DATABASE kelompok05_db ENCODING 'UTF8';
CREATE USER app_local WITH PASSWORD 'password_lokal';
\q
```

Nama database (`kelompok05_db`) dan nama user (`app_local`) harus sama di semua anggota. Password boleh berbeda.

### 5. Impor skema

Jalankan dari terminal biasa (bukan di dalam psql), di dalam folder `personal/app`:

```
psql -U postgres -d kelompok05_db -f sql/schema.sql
```

File ini membuat tabel `anggota`, `pertanyaan`, dan `jawaban`, mengisi data anggota, dan memberi hak akses minimum kepada `app_local`. Aman dijalankan berulang.

Cek hasilnya:

```
psql -U postgres -d kelompok05_db
\dt
SELECT * FROM anggota;
```

### 6. Buat file lokal (tidak ikut repo)

`personal/identity.php`:

```php
<?php
define('MEMBER_ROUTE', 'm0'); // m0 = ketua, m1..m4 = anggota
define('MEMBER_NAMA', 'Nama Mahasiswa');
define('MEMBER_NIM', '1030xxxxxxxx');
define('MEMBER_MOD_KEY', 'kunci-moderasi-lokal'); // kunci pemilik untuk fitur moderasi
```

`personal/config/db.php`:

```php
<?php
return [
  'host' => '127.0.0.1',
  'port' => '5432',
  'name' => 'kelompok05_db',
  'user' => 'app_local',
  'pass' => 'password_lokal',
];
```

`personal/config/.htaccess`:

```
Require all denied
```

Pastikan `http://localhost/personal/config/db.php` menampilkan **403 Forbidden**.

### 7. Siapkan frontend

Buat `personal/qna.php`, `personal/qna-tanya.php`, dan `personal/qna-jawab.php` yang memanggil `app/services/qna_service.php`. Setiap anggota bebas membuat tampilan sendiri; backend tetap sama.

### 8. Jalankan

- Nyalakan **Apache** di XAMPP Control Panel.
- Pastikan layanan PostgreSQL berstatus **Running** (`services.msc`).
- Buka `http://localhost/personal/` (personal page) dan `http://localhost/personal/qna.php` (aplikasi Q&A).

## Skema database

| Tabel | Kolom utama |
|---|---|
| `anggota` | `route_id` (PK), `nim`, `nama` |
| `pertanyaan` | `id`, `site_id` (FK pemilik ruang Q&A), `route_id` (FK server penerima), `nama`, `email` (opsional, privat), `topik`, `isi`, `upvote`, `disembunyikan`, `created_at` |
| `jawaban` | `id`, `pertanyaan_id` (FK), `site_id` (FK pemilik ruang Q&A), `route_id` (FK server pengirim), `isi`, `created_at` |
| `php_sessions` | `id` (PK), `data` (berseri base64), `last_activity` — sesi PHP bersama untuk semua server di balik load balancer |

`site_id` pada `pertanyaan` menentukan personal page yang memiliki ruang Q&A. Nilainya berasal dari `MEMBER_ROUTE` di `identity.php`. `route_id` tetap mencatat server/anggota yang menerima data, sesuai konsep route pada tugas. Saat skema dijalankan ulang, baris lama yang belum memiliki `site_id` otomatis diisi dari `route_id`.

Skema lengkap ada di `sql/schema.sql`.

Saat skema dijalankan ulang setelah update, tabel `php_sessions` ikut dibuat. Semua server yang berada di balik load balancer memakai tabel ini untuk menyimpan sesi PHP (token CSRF, daftar upvote, Mode Pemilik), sehingga sesi tetap utuh walau request mendarat di server berbeda. Jika tabel belum ada, aplikasi otomatis memakai sesi file lokal sebagai fallback.

## Keamanan

- Semua query memakai PDO dengan prepared statement.
- Semua data yang ditampilkan melewati `htmlspecialchars()`.
- Validasi input dilakukan di sisi klien (JavaScript) dan di sisi server (PHP).
- Kode tidak berisi kredensial. Koneksi selalu membaca `config/db.php`.
- User database aplikasi (`app_local`) hanya memiliki hak `SELECT`, `INSERT`, `UPDATE`, dan `DELETE`.

## Alur kerja Git

1. Jangan push langsung ke `main`.
2. Setiap fitur dikerjakan di branch sendiri:
   ```
   git checkout -b fitur/nama-fitur
   git add .
   git commit -m "Deskripsi singkat"
   git push -u origin fitur/nama-fitur
   ```
3. Buat Pull Request di GitHub.
4. Ketua menggabungkan (merge) setelah di-review minimal satu anggota lain.
5. Setelah merge, semua anggota memperbarui folder `app/`:
   ```
   cd personal/app
   git checkout main
   git pull
   ```
   Frontend di `personal/` tidak tersentuh oleh `git pull` ini.

## Uji keamanan sederhana

Masukkan teks berikut ke form pertanyaan. Keduanya harus tersimpan dan tampil sebagai teks biasa, tanpa error dan tanpa menjalankan skrip:

```
<script>alert(1)</script>
' OR '1'='1
```

## Catatan

Pada Tugas 1, setiap laptop memiliki database lokal sendiri, sehingga data di satu laptop belum terlihat di laptop lain. Setelah UTS, database lokal diganti satu database PostgreSQL terpusat di server ketua dengan mengubah isi `config/db.php`.
