# Laporan UAS — GradPath (Sistem Kuota & Bimbingan Tugas Akhir)

## 1. Identitas
- **Nama:** [Isi nama]
- **NIM:** [Isi NIM]
- **Mata kuliah:** [Isi mata kuliah]
- **Dosen pengampu:** [Isi dosen pengampu]
- **Tanggal:** [Isi tanggal]
- **Proyek:** GradPath
- **Tema:** Tema 5 — Sistem Kuota & Bimbingan Tugas Akhir (Final Project Vibe Coding)
- **Stack:** Laravel 10 (PHP 8.1) + MySQL 8 (InnoDB) + Sanctum, klien React + Vite + TypeScript
- **Aktor:** Mahasiswa, Dosen, Kaprodi
- **Repo:** berisi kode + dokumen (`REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md`, `prompt.txt`)

## 2. Latar Belakang & Masalah
Pendaftaran bimbingan tugas akhir rawan *race condition*: bila sisa kuota dosen tinggal 1 dan beberapa permintaan persetujuan masuk bersamaan, implementasi naif (cek kuota lalu simpan terpisah) dapat meloloskan lebih dari satu mahasiswa sehingga kuota terlampaui. GradPath dirancang agar **keputusan kuota final ditentukan server + database** secara atomik, bukan oleh UI.

## 3. Kebutuhan & Aturan Bisnis (ringkas)
- Kuota dosen: `terisi <= kuota` (default kuota 5).
- Satu mahasiswa hanya boleh punya **satu pengajuan aktif** (`diajukan`/`disetujui`) dan **satu pembimbing aktif**.
- Status pengajuan: `diajukan -> disetujui | ditolak | dibatalkan`.
- Aksi: Mahasiswa mengajukan/membatalkan (saat `diajukan`); Dosen/Kaprodi menyetujui/menolak (saat `diajukan`, alasan wajib untuk tolak); Kaprodi membatalkan persetujuan (`disetujui`, alasan wajib).
- Kuota berubah **hanya** saat persetujuan (+1) dan pembatalan persetujuan yang sudah disetujui (-1). Tolak/batal-diajukan tidak mengubah kuota.
- Respons API: sukses `{data, meta}`; error `{message, code, errors?, request_id}`. Klien menampilkan `code + message` apa adanya.

Rincian lengkap: [REQUIREMENTS.md](REQUIREMENTS.md).

## 4. Arsitektur
Arsitektur 3-tier:
1. **Klien (React/Vite, `client/`)** — UI, memanggil REST API lewat satu lapisan `client/src/services/api.ts` (Bearer token di `sessionStorage`); tidak menghitung kuota.
2. **API (Laravel)** — auth Sanctum, otorisasi per peran (middleware/policy gate awal), validasi, controller tipis -> service domain.
3. **Database (MySQL 8/InnoDB)** — constraint (`CHECK`, `UNIQUE` generated column), transaksi, kunci baris.

Rincian: [ARCHITECTURE.md](ARCHITECTURE.md).

## 5. Perancangan Data & Kekokohan Kuota
Tabel inti: `users`, `dosens(kuota, terisi)`, `pengajuans`, `pembimbings`.

Mekanisme pengaman berlapis:
- **Transaksi** `DB::transaction` untuk operasi yang mengubah kuota.
- **Kunci baris** `SELECT ... FOR UPDATE` dengan urutan konsisten (dosen -> pengajuan -> pembimbing) untuk mencegah deadlock.
- **Update atomik bersyarat** (persetujuan): `UPDATE dosens SET terisi = terisi + 1 WHERE id = ? AND terisi < kuota`; jika affected rows = 0 -> `409 KUOTA_PENUH` (rollback).
- **Constraint DB**: `CHECK (terisi <= kuota)`, unique pengajuan aktif per mahasiswa, unique pembimbing aktif per mahasiswa (jaring pengaman terakhir).
- **Idempotensi keputusan**: cek status setelah lock; keputusan ulang -> `409 SUDAH_DIPUTUSKAN`.
- **Error mapping**: 409 konflik domain/kuota, 422 validasi, 401/403 auth/otorisasi; deadlock MySQL 1213 di-retry terbatas.

## 6. Implementasi
- **Backend:** `PengajuanService` (logika domain/transaksi), `PengajuanController` (tipis), `PengajuanResource` (bentuk respons `alasan`), middleware auth/peran, seeder demo.
- **Klien:** halaman Mahasiswa (pilih dosen, ajukan, lihat status/batalkan), Dosen (setujui/tolak alasan wajib, lihat kuota), Kaprodi (monitor kuota, daftar pengajuan terpaginasi+filter status, setujui/tolak/batalkan-persetujuan dengan alasan wajib, ubah kuota dosen). Error 409/422 ditampilkan sebagai toast (code+message) lalu data dimuat ulang.
- **Repo hygiene:** tanpa rahasia (`.env` diabaikan), `prompt.txt` sebagai log.

## 7. Pengujian & Bukti
- **Test otomatis backend:** `php artisan test` — 82 passed (471 assertions) (fitur/service, termasuk E-01/E-07 level service, constraint DB, dan test ubah kuota Kaprodi).
- **E-01 (service, konkurensi nyata, DB test `gradpath_test`):** 20/20 run lulus (1 sukses, 2 ditolak `KUOTA_PENUH`, `terisi` tetap 5) + kontrol negatif & uji mutasi `whereColumn`.
- **E-07 (service, dosen dan Kaprodi memutuskan pengajuan yang sama bersamaan — setujui-setujui, setujui-tolak, tolak-setujui, tolak-tolak):** 20/20 run lulus (state akhir konsisten). *Catatan: urutan start proses belum diacak (pada sampel, satu sisi cenderung menang) — bias urutan, bukan bukti aman. Skenario setujui vs batalkan persetujuan adalah 6.1c dan belum diuji.*
- **E-01 versi HTTP (Apache Laragon, bukan `php artisan serve`):** 5/5 run **LULUS** lewat `scripts/demo-e01-http.ps1` (2 proses paralel `Start-Job`, start_at UTC bersama; selisih kirim 12-47 ms). Hasil tiap run: 1x HTTP 200 + 1x HTTP 409 `KUOTA_PENUH`, kuota akhir 5/5, tepat 1 pengajuan disetujui. Termasuk variasi aktor **dosen-vs-Kaprodi**.
- **Uji manual browser (3 peran):** alur ajukan/setujui/tolak/batalkan-persetujuan; pesan 409/validasi tampil; reload setelah konflik.

**Catatan jujur:** bukti E-01 HTTP menunjukkan skenario rebutan slot terakhir aman pada jalur HTTP nyata; ini **bukan** klaim semua masalah konkurensi selesai. Batasan yang belum terbukti: 6.1c (persetujuan vs pembatalan persetujuan bersamaan), retry deadlock MySQL 1213 belum diuji paralel, dan bias urutan start pada E-07. Item 6.2-6.5 juga belum tuntas.

## 8. Cara Demo (±5 menit)
1. `php artisan migrate:fresh --seed` (reset data).
2. Login `hendra@gradpath.test` / `password`: kuota 4/5, ada Nadia & Gilang (`diajukan`).
3. Setujui Nadia -> kuota 5/5. Setujui Gilang -> 409 `KUOTA_PENUH` (Gilang tetap `diajukan`).
4. Tampilkan Kaprodi (monitor kuota/paginasi/filter, alasan wajib tolak/batalkan-persetujuan).
5. Jalankan `powershell -ExecutionPolicy Bypass -File .\scripts\demo-e01-http.ps1` -> tampil 1x200, 1x409, `LULUS`, kuota 5/5.

## 9. Keterbatasan & Pekerjaan Lanjutan
- 6.1c (persetujuan vs pembatalan persetujuan bersamaan) belum diuji.
- Konkurensi fitur ubah kuota Kaprodi **belum diuji** (service/endpoint/UI sudah ada dan diuji fungsional, bukan diuji paralel).
- Retry deadlock MySQL 1213 ada di kode, tetapi **belum diuji paralel**.
- E-07 lulus 20/20, namun ada **bias urutan start** (belum diacak) — bukan bukti aman.
- 6.5 sebagian: constraint DB sudah jadi `tests/Feature/DatabaseConstraintTest.php`; 6.2-6.4 belum.
- Pencarian `?q=` Kaprodi di UI belum diimplementasi; filter status sudah.
- E-01 HTTP membuktikan satu skenario inti; pengujian konkurensi lebih luas tetap disarankan.

## 10. Kesimpulan
GradPath memenuhi tujuan utama Tema 5 pada skenario inti: kuota dosen dijaga oleh transaksi + kunci + update atomik + constraint DB, dengan bukti lulus pada uji konkurensi E-01 (service dan HTTP Apache). Batasan yang belum diuji dinyatakan apa adanya.
