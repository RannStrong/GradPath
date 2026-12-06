# GradPath

Sistem kuota & bimbingan tugas akhir (Tema 5, Final Project Vibe Coding).

Aktor: **Mahasiswa**, **Dosen**, **Kaprodi**.

## Status

Implementasi bertahap. Sudah ada: skema/migrasi/constraint (Tahap 1-2), service persetujuan/tolak/batal (Tahap 4.3/4.3b/4.3c), uji konkurensi E-01/E-07 level service, dan kerangka API auth + endpoint baca (dosen/pengajuan). Endpoint tulis pengajuan/keputusan dan UI belum lengkap. Lihat [TASKS.md](TASKS.md).

> **Masalah utama (kuota dosen) belum boleh dinyatakan selesai** sebelum
> uji konkurensi nyata lulus (termasuk lewat HTTP): 3 request bersamaan -> tepat 1 sukses, 2 ditolak
> HTTP 409, dan `terisi` tidak pernah melebihi `kuota`.

## Stack

- Laravel 10 / PHP 8.1
- MySQL 8 (InnoDB)
- Arsitektur 3-tier: klien → REST API JSON (MVC) → database relasional

## Setup

Prasyarat: PHP >= 8.1, Composer, MySQL 8, Node.js (untuk aset nanti).

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Buat database:

```sql
CREATE DATABASE gradpath CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE gradpath_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Sesuaikan `DB_*` di `.env`, lalu:

```bash
php artisan migrate --seed
php artisan serve
```

Akun demo (password semua akun: `password` — sederhana, **jelas palsu**, hanya untuk lokal/demo):

| Role | Nama | Email | Keterangan |
|---|---|---|---|
| Kaprodi | Ibu Kaprodi Sari | kaprodi@gradpath.test | dapat memutuskan pengajuan |
| Dosen | Dr. Hendra | hendra@gradpath.test | kuota 5, terisi 4 (masih 1 slot) |
| Dosen | Dr. Ratna | ratna@gradpath.test | kuota 5, terisi 5 (penuh) |
| Dosen | Dr. Sinta | sinta@gradpath.test | kuota 5, terisi 2 |
| Dosen | Dr. Budi | budi@gradpath.test | kuota 3, terisi 0 |
| Mahasiswa | Nadia | nadia@gradpath.test | pengajuan `diajukan` ke Dr. Hendra |
| Mahasiswa | Gilang | gilang@gradpath.test | pengajuan `diajukan` ke Dr. Hendra |
| Mahasiswa | Andi/Bella/Citra/Dimas | andi/bella/citra/dimas@gradpath.test | bimbingan aktif Dr. Hendra |
| Mahasiswa | Eka/Fajar/Gita/Hana/Indra | eka/fajar/gita/hana/indra@gradpath.test | bimbingan aktif Dr. Ratna |
| Mahasiswa | Joko/Kiki | joko/kiki@gradpath.test | bimbingan aktif Dr. Sinta |

## Menjalankan test

Konfigurasi test memakai MySQL `gradpath_test` (bukan SQLite) karena constraint
yang diuji adalah fitur khas MySQL: `CHECK`, generated column, dan `UNIQUE`.

Saat ini `php artisan test` baru berisi 2 test contoh bawaan Laravel. Itu
**bukan** bukti kualitas atau bukti constraint. Skenario constraint sudah
diverifikasi manual lewat skrip sekali jalan, tetapi belum dipindahkan ke
`tests/Feature`; pemindahan itu tugas 6.5.

```bash
php artisan test
```

## Skema inti

- `dosens.kuota` (default 5) + `dosens.terisi` + `CHECK (terisi <= kuota)`.
  Persetujuan nanti memakai conditional update atomik:
  `UPDATE dosens SET terisi = terisi + 1 WHERE id = ? AND terisi < kuota`.
- `pengajuans.mahasiswa_aktif_id` (generated, `UNIQUE`): satu mahasiswa hanya
  boleh punya satu pengajuan aktif (`diajukan`/`disetujui`).
- `pembimbings.mahasiswa_aktif_id` (generated, `UNIQUE`): satu mahasiswa hanya
  boleh punya satu pembimbing aktif.
