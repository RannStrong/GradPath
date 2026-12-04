# TASKS — GradPath

Sistem kuota & bimbingan tugas akhir (Tema 5, Final Project Vibe Coding).

## Aturan inti yang tidak boleh dilanggar

- Kuota maksimal dosen = 5 mahasiswa (default, bisa diatur per dosen).
- Persetujuan ke-(kuota+1) harus **ditolak mutlak** dengan HTTP 409.
- Validasi final di server + database, bukan hanya klien.
- Satu transaksi DB dengan **conditional update atomik** atau `SELECT ... FOR UPDATE`.
- Constraint DB: `terisi <= kuota` dan satu mahasiswa hanya punya satu pengajuan/pembimbing aktif.
- Jika proses gagal di tengah, seluruh transaksi rollback.
- Server tidak boleh macet saat penolakan terjadi.

## Tahap pengerjaan

### Tahap 1 — Scaffold proyek (selesai)

- [x] Laravel 10 + PHP 8.1 + MySQL 8.
- [x] Konfigurasi `.env` / `.env.example` → database `gradpath`.
- [x] Struktur 3-tier: klien, REST API JSON (MVC), database relasional.
- [x] Enum domain: `Role`, `StatusPengajuan`.
- [x] Seeder akun demo (kaprodi, 2 dosen, 3 mahasiswa).

### Tahap 2 — Migrasi & constraint database (selesai)

- [x] `users`: kolom `nama`, `role` (`mahasiswa`/`dosen`/`kaprodi`).
- [x] `dosens`: profil dosen + `kuota` + `terisi`, `CHECK (terisi <= kuota)`.
- [x] `pengajuans`: judul/proposal/status + generated column unik
      `mahasiswa_aktif_id` agar satu mahasiswa hanya punya satu pengajuan aktif
      (`menunggu`/`disetujui`).
- [x] `pembimbings`: relasi mahasiswa–dosen–pengajuan + generated column unik
      `mahasiswa_aktif_id` agar satu mahasiswa hanya punya satu pembimbing aktif.
- [x] Model Eloquent + factory untuk seluruh tabel.
- [x] `phpunit.xml` diarahkan ke MySQL `gradpath_test` (bukan SQLite) karena
      constraint yang diuji adalah fitur MySQL.

### Tahap 3 — Autentikasi & otorisasi

- [ ] Endpoint login/logout (Sanctum token).
- [ ] Middleware/guard role: mahasiswa, dosen, kaprodi.
- [ ] Policy: mahasiswa hanya boleh melihat/mengubah pengajuannya sendiri.

### Tahap 4 — API pengajuan & persetujuan

- [ ] `POST /api/pengajuan` — mahasiswa mengajukan judul + memilih dosen.
- [ ] `GET /api/pengajuan` — daftar sesuai role.
- [ ] `POST /api/pengajuan/{id}/setujui` — dosen/kaprodi.
- [ ] `POST /api/pengajuan/{id}/tolak` — dosen/kaprodi + alasan.
- [ ] Persetujuan memakai satu transaksi:
      1. conditional update `UPDATE dosens SET terisi = terisi + 1 WHERE id = ? AND terisi < kuota`;
      2. jika affected rows = 0 → rollback + HTTP 409;
      3. update status pengajuan + insert `pembimbings` dalam transaksi yang sama.
- [ ] Idempotensi: pengajuan yang sudah diputus tidak bisa diproses ulang.

### Tahap 5 — Uji konkurensi (gerbang utama, belum boleh diklaim selesai)

- [ ] Siapkan Dosen A kuota 5, terisi 4.
- [ ] Tembak 3 request persetujuan bersamaan.
- [ ] Assert: tepat 1 sukses, 2 gagal HTTP 409 dengan pesan jelas.
- [ ] Assert: `terisi` akhir = 5 dan tidak pernah > 5.
- [ ] Assert: jumlah `pembimbings` aktif Dosen A = 5.
- [ ] Assert: request yang ditolak tidak meninggalkan baris parsial (rollback).
- [ ] Assert: server tetap merespons request lain (tidak deadlock/macet).
- [ ] Baru setelah semua assert lulus, masalah utama boleh dinyatakan selesai.

### Tahap 6 — Klien

- [ ] Halaman login.
- [ ] Dashboard mahasiswa: ajukan proposal, lihat status.
- [ ] Dashboard dosen: daftar pengajuan + sisa kuota + tombol setujui/tolak.
- [ ] Dashboard kaprodi: monitoring kuota & pengajuan.
- [ ] Tangani HTTP 409 di UI dengan pesan yang jelas.

### Tahap 7 — Hardening & observability

- [ ] Rate limit endpoint persetujuan.
- [ ] Log setiap keputusan (actor, pengajuan, hasil, alasan).
- [ ] Index & query review.
- [ ] Konfigurasi produksi (debug off, cache config/route).

### Tahap 8 — Dokumentasi & demo

- [ ] README final + diagram alur.
- [ ] Panduan menjalankan uji konkurensi.
- [ ] Data demo siap presentasi.
