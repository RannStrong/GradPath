# GradPath

Sistem kuota & bimbingan tugas akhir (Tema 5, Final Project Vibe Coding).

Aktor: **Mahasiswa**, **Dosen**, **Kaprodi**.

## Status

Fitur inti sudah terhubung end-to-end (API Laravel + klien React/Vite) dan diuji manual untuk tiga peran.

- Skema/migrasi/constraint (kuota, pengajuan aktif unik, pembimbing aktif unik).
- Service persetujuan/tolak/batal/batalkan-persetujuan dengan transaksi + locking atomik.
- Endpoint REST API auth + baca + tulis (Sanctum).
- Klien React (`client/`) terhubung ke API lewat `client/src/services/api.ts`.
- E-01 (konkurensi persetujuan, slot terakhir): **lulus level service (20/20)** dan **lulus versi HTTP lewat Apache Laragon (5/5, termasuk variasi dosen-vs-Kaprodi)**.

> **Catatan jujur soal konkurensi:** skenario E-01 sudah dibuktikan pada jalur HTTP nyata (Apache/middleware/controller/service/DB), **bukan** `php artisan serve`. Ini **bukan** bukti semua masalah konkurensi selesai. Batasan yang belum terbukti: 6.1c (persetujuan vs pembatalan persetujuan bersamaan), retry deadlock MySQL 1213 belum diuji paralel, dan bias urutan start pada E-07. 6.5 sebagian (constraint DB); 6.2-6.4 belum — lihat [TASKS.md](TASKS.md).

Lihat [TASKS.md](TASKS.md) untuk status tugas, dan [LAPORAN_UAS.md](LAPORAN_UAS.md) untuk ringkasan laporan.

## Stack

- Laravel 10 / PHP 8.1
- MySQL 8 (InnoDB)
- Sanctum (token Bearer)
- Klien: React + Vite + TypeScript (`client/`)
- Arsitektur 3-tier: klien -> REST API JSON -> database relasional

## Setup backend (API)

Prasyarat: PHP >= 8.1, Composer, MySQL 8.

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

Sesuaikan `DB_*` di `.env` (`DB_DATABASE=gradpath`).

> **Catatan:** `DemoSeeder` hanya berjalan di database bernama `gradpath` (pengaman agar data demo tidak menimpa database lain, termasuk `gradpath_test` yang dipakai uji konkurensi). Karena itu `.env` harus memakai `DB_DATABASE=gradpath` untuk seeding. Database `gradpath_test` juga harus dibuat untuk menjalankan `php artisan test`.

Lalu:

```bash
php artisan migrate --seed
```

Jalankan API:

- **Apache Laragon (disarankan untuk demo/E-01 HTTP):** arahkan vhost ke folder `public/` proyek ini. Pada environment pengembangan ini API merespons di `http://gradpath.test/public/api/...` (jika docroot mengarah ke root proyek) atau `http://gradpath.test/api/...` (jika docroot ke `public/`).
- **Dev cepat (bukan untuk bukti konkurensi HTTP):** `php artisan serve --host=127.0.0.1 --port=8000` (URL `http://127.0.0.1:8000/api`).

## Setup klien (React/Vite)

Prasyarat: Node.js + npm.

```bash
cd client
npm install
cp .env.example .env
npm run dev
```

`client/.env`:

```env
VITE_API_TARGET=http://localhost:8000
```

Sesuaikan `VITE_API_TARGET` dengan origin API Anda (mis. `http://localhost:8000` saat pakai `php artisan serve`, atau sesuai konfigurasi Laragon).

Klien dev default: `http://localhost:5173`.

## Akun demo (seeder)

Password semua akun demo: `password` (palsu/lokal saja). Jalankan `php artisan migrate:fresh --seed` untuk reset data demo (**hanya DB `gradpath`**).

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

```bash
php artisan test
```

Catatan: `php artisan test` **82 passed (471 assertions)**. Suite backend mencakup test fitur/service termasuk E-01/E-07 level service, test constraint DB (`DatabaseConstraintTest`), dan test ubah kuota Kaprodi (`DosenApiTest`). Skenario 6.1c/6.2-6.4 belum lengkap; konkurensi ubah kuota belum diuji.

## Demo E-01 (konkurensi, bukti HTTP)

Syarat: Apache + MySQL Laragon menyala, API merespons (bukan `php artisan serve`).

```bash
php artisan migrate:fresh --seed
powershell -ExecutionPolicy Bypass -File .\scripts\demo-e01-http.ps1
```

Hasil yang diharapkan: satu HTTP `200`, satu HTTP `409` (`KUOTA_PENUH`), kuota akhir `5/5`, output `LULUS`.

Variasi aktor (dosen-vs-Kaprodi):

```bash
powershell -ExecutionPolicy Bypass -File .\scripts\demo-e01-http.ps1 -EmailA hendra@gradpath.test -EmailB kaprodi@gradpath.test
```

Jika base URL berbeda, pakai `-BaseUrl` (contoh: `-BaseUrl "http://gradpath.test/public"`).

## Skema inti

- `dosens.kuota` (default 5) + `dosens.terisi` + `CHECK (terisi <= kuota)`.
  Persetujuan memakai update atomik bersyarat:
  `UPDATE dosens SET terisi = terisi + 1 WHERE id = ? AND terisi < kuota`.
- `pengajuans.mahasiswa_aktif_id` (generated, `UNIQUE`): satu mahasiswa hanya
  boleh punya satu pengajuan aktif (`diajukan`/`disetujui`).
- `pembimbings.mahasiswa_aktif_id` (generated, `UNIQUE`): satu mahasiswa hanya
  boleh punya satu pembimbing aktif.

## Skenario demo manual (5 menit)

1. `php artisan migrate:fresh --seed` (reset data demo).
2. Login `hendra@gradpath.test` / `password` (Dosen): tampil kuota 4/5, dua pengajuan masuk (Nadia, Gilang).
3. Setujui **Nadia** -> kuota jadi 5/5, Nadia pindah ke "Mahasiswa Bimbingan Saya".
4. Setujui **Gilang** -> toast 409 `KUOTA_PENUH` (server yang memutus), Gilang tetap `diajukan`.
5. (Opsional Kaprodi) Login `kaprodi@gradpath.test`: lihat daftar/paginasi/filter, tolak/batalkan-persetujuan dengan alasan wajib.
6. Bukti konkurensi HTTP: jalankan `scripts/demo-e01-http.ps1` (lihat 1x200, 1x409, `LULUS`, kuota 5/5).

## Dokumen

- [REQUIREMENTS.md](REQUIREMENTS.md) — kebutuhan & aturan bisnis
- [ARCHITECTURE.md](ARCHITECTURE.md) — arsitektur & kontrak API
- [RULES.md](RULES.md) — aturan teknis (ACID/locking/kode error)
- [TASKS.md](TASKS.md) — status pekerjaan
- [LAPORAN_UAS.md](LAPORAN_UAS.md) — ringkasan laporan UAS
- [prompt.txt](prompt.txt) — log prompt/keputusan
