# TASKS.md — Sistem Kuota & Bimbingan Tugas Akhir

Papan tugas untuk memandu eksekusi AI. Kerjakan **satu tugas per prompt**, urut dari atas.

## Aturan kerja (wajib dibaca AI sebelum setiap tugas)

1. Baca `REQUIREMENTS.md`, `ARCHITECTURE.md`, dan `RULES.md` di root repo sebelum menulis kode.
2. Kerjakan hanya tugas yang diminta. Jangan mengubah file di luar cakupan tugas.
3. Kuota dosen **tidak boleh** dicek di sisi klien saja. Validasi final wajib di server dan database.
4. Setiap operasi yang mengubah kuota harus berada dalam **satu transaksi** dan tahan terhadap permintaan bersamaan (race condition).
5. Jangan memasukkan password, `APP_KEY`, atau isi `.env` ke kode maupun `prompt.txt`.
6. Setelah tugas selesai, jelaskan apa yang diubah dan cara mengujinya.

Status: `[ ]` belum, `[~]` sedang dikerjakan, `[x]` selesai, `[-]` tidak berlaku.

---

## Tahap 1 — Perencanaan (Hari 1)

- [x] 1.1 Buat `prompt.txt` di root repo (format: tanggal, tujuan, prompt, hasil).
- [x] 1.2 Tentukan aktor: Mahasiswa, Dosen, Kaprodi.
- [x] 1.3 Tentukan aturan bisnis: kuota maksimal 5 per dosen, satu mahasiswa hanya satu pembimbing aktif, status pengajuan (diajukan, disetujui, ditolak, dibatalkan).
- [x] 1.4 Tulis `REQUIREMENTS.md` (fitur, aturan bisnis, skenario normal dan skenario ekstrem). *Selesai: mencakup aktor/hak akses, fitur, aturan bisnis, siklus status, skenario normal, skenario ekstrem, serta keputusan penyetuju dan pembatalan.*

## Tahap 2 — Perancangan (Hari 1–2)

- [x] 2.1 Tulis `ARCHITECTURE.md`: struktur 3-tier (klien, REST API, database) dan alur data. *Selesai: tanggung jawab tiap lapisan, daftar endpoint, alur persetujuan/pembatalan, urutan penguncian dosen lalu pengajuan, penanganan 409/403/422, dan skenario E-07.*
- [x] 2.2 Rancang ERD: pengguna, dosen (kolom `kuota`, `terisi`), pengajuan bimbingan. *Selesai: ERD Mermaid di `ARCHITECTURE.md` mencakup `users`, `dosens`, `pengajuans`, `pembimbings` beserta `CHECK (terisi <= kuota)`, unique pengajuan aktif, dan unique pembimbing aktif.*
- [x] 2.3 Tulis `RULES.md`: standar kode, penamaan, dan aturan ACID (transaksi + penguncian baris). *Selesai: `RULES.md` memuat standar transaksi/ACID, urutan kunci, larangan, penamaan, kode error, format JSON, dan aturan pengujian.*
- [x] 2.4 Putuskan strategi kuota: update atomik bersyarat atau `SELECT ... FOR UPDATE`, ditambah constraint database. *Selesai: `RULES.md` menetapkan `lockForUpdate()` + update atomik `terisi = terisi + 1 WHERE terisi < kuota`, pemeriksaan jumlah baris (0 = `KUOTA_PENUH` 409), dan `CHECK` sebagai jaring pengaman terakhir.*

## Tahap 3 — Audit proyek yang ada (Hari 2)

- [x] 3.1 Buat branch Git baru sebelum mengubah apa pun. *(branch `feat/tahap-1-3-dokumentasi`)*
- [-] 3.2 Tinjau controller/service alokasi dosen: apakah masih pola cek lalu simpan tanpa transaksi? *Tidak berlaku — repo dibangun dari nol dan belum ada kode alokasi untuk diaudit. Pola cek-lalu-simpan dicatat sebagai risiko desain, bukan temuan audit.*
- [ ] 3.3 Catat celah race condition yang ditemukan di `prompt.txt` dan `ARCHITECTURE.md`. *`prompt.txt` sudah mencatat "Risiko Desain (Belum Diverifikasi)". `ARCHITECTURE.md` sudah ada dan memuat catatan konkurensi belum selesai/belum diuji, tetapi belum ada bagian berlabel "Risiko Desain (Belum Diverifikasi)"; centang setelah label/catatan risiko desain eksplisit ditambahkan di `ARCHITECTURE.md`.*

## Tahap 4 — Backend (Hari 2–4)

- [x] 4.1 Migrasi: tambahkan kolom `kuota` dan `terisi` pada dosen, constraint `CHECK (terisi <= kuota)` (MySQL 8). *Terverifikasi: update `terisi = 6` saat `kuota = 5` ditolak `ERROR 3819`.*
- [x] 4.2 Tambahkan constraint unik agar satu mahasiswa tidak punya lebih dari satu pengajuan aktif. *Terverifikasi: insert pengajuan aktif kedua ditolak `ERROR 1062`; pembimbing aktif juga unik per mahasiswa.*
- [x] 4.3 Implementasi alokasi dalam satu transaksi: kunci baris dosen, cek kuota, tambah `terisi`, simpan pengajuan. *`PengajuanService::setujui` dalam `DB::transaction`, kunci dosen -> pengajuan, update atomik `terisi = terisi + 1 WHERE id = ? AND terisi < kuota`, rollback jika 0 baris. 7 feature test fungsional lulus (35 assertion). Retry deadlock 1213 belum diuji; konkurensi belum dinyatakan selesai.*
- [x] 4.3b Service tolak dan batalkan oleh mahasiswa (pengajuan diajukan, tidak mengubah kuota). *Level service; test fungsional (8 test) dan uji mutasi pemeriksaan status lulus; konkurensi (E-07) belum diuji.*
- [x] 4.3c Pembatalan oleh Kaprodi atas pengajuan disetujui (`terisi` berkurang 1 dan pembimbing dinonaktifkan dalam satu transaksi, urutan kunci dosen, pengajuan, pembimbing). *Level service; 7 test fungsional dan uji mutasi pemeriksaan status lulus; konkurensi (E-07, 6.1c) belum diuji; alasan pembatalan memakai kolom `alasan_penolakan` (celah skema, dicatat di REQUIREMENTS).*
- [x] 4.4 Endpoint REST API (baca): daftar dosen beserta sisa kuota, daftar/detail pengajuan (scoped per peran), + DemoSeeder. *GET /api/dosens, GET /api/pengajuans (filter status/q untuk kaprodi), GET /api/pengajuans/{id} lewat policy; API Resource + eager loading + paginasi. Endpoint tulis belum ada.*
- [x] 4.4b Endpoint REST API (tulis): ajukan bimbingan, setujui/tolak/batalkan. *Controller tipis memanggil PengajuanService; tanpa ubah terisi di controller; 1062 pengajuan aktif ganda -> 409. Ajukan ke dosen penuh diizinkan (E-05), penolakan kuota di persetujuan. Test HTTP lulus (termasuk 201->409 klik ganda, KUOTA_PENUH, SUDAH_DIPUTUSKAN, 422 alasan kosong).*
- [x] 4.5 Penanganan error yang jelas: kuota penuh (HTTP 409), data tidak valid (422), tidak berwenang (403). *Endpoint baca+tulis selesai; error 401/403/404/409/422 terpetakan di handler (termasuk PengajuanException + 1062 aktif ganda -> 409) dan teruji HTTP; klien belum ada.*
- [x] 4.6 Autentikasi dan otorisasi per peran. *Sanctum login/logout/me; middleware peran; policy pengajuan sebagai gerbang awal (validasi final tetap di service); handler error JSON + request_id tanpa kebocoran detail DB.*
- [x] 4.7 Ubah kuota dosen oleh Kaprodi (N-06 / aturan bisnis 6). *Service `PengajuanService::ubahKuota` (Kaprodi-only, transaksi+retry deadlock, lock dosen, tolak kuota < terisi 409 `KUOTA_DI_BAWAH_TERISI`, CHECK 3819 -> 500 `KUOTA_INVARIAN_TERLANGGAR`), endpoint `PATCH /api/dosens/{dosen}/kuota` + FormRequest + `DosenResource`, UI Kaprodi (tombol+modal+toast+reload). Test fungsional level HTTP/service lulus; uji mutasi guard lulus. **Konkurensi ubah kuota belum diuji.** Test terbaru: 82 passed (471 assertions).*

## Tahap 5 — Klien (Hari 4–5)

- [x] 5.1 Halaman mahasiswa: pilih dosen, ajukan, lihat status. *Dashboard Mahasiswa tersambung ke API (GET dosen/pengajuan, ajukan, batalkan). Uji manual/smoke: login+me OK; batalkan lalu ajukan ulang OK; dobel-ajukan -> 409 `PENGAJUAN_AKTIF_SUDAH_ADA`; ajukan ke dosen penuh diterima server (status diajukan, tombol dinonaktifkan hanya UX) sesuai E-05/BR-04/BR-07; 409 ditampilkan apa adanya lalu reload. `npm run build` lulus.*
- [x] 5.2 Halaman dosen/Kaprodi: setujui atau tolak, lihat sisa kuota. *Dashboard Dosen & Kaprodi tersambung ke API (setujui/tolak dengan alasan wajib; Kaprodi batalkan-persetujuan dengan alasan wajib; kuota `terisi/kuota/sisa_kuota` dari server; daftar pengajuan Kaprodi terpaginasi meta server). Diuji manual di browser untuk tiga peran.*
- [x] 5.3 Tampilkan pesan yang ramah saat kuota penuh, tanpa membuat halaman macet. *Error API (termasuk 409 `KUOTA_PENUH`/`SUDAH_DIPUTUSKAN`) ditampilkan apa adanya sebagai toast (code+message); data dimuat ulang setelah 409/sukses; tombol dinonaktifkan saat request berjalan. Diuji manual di browser.*
- [x] 5.4 Klien memanggil REST API (bukan akses database langsung). *Semua akses data/aksi lewat `client/src/services/api.ts` (REST Laravel, Bearer token); mock server/akses DB langsung dihapus. Diuji manual di browser untuk tiga peran.*

## Tahap 6 — Pengujian (Hari 5–6)

- [x] 6.1 **Uji konkurensi (inti demo):** dosen kuota 5 dengan 4 terisi, kirim 3 request bersamaan (proses paralel nyata, data di-commit ke `gradpath_test`). Hasil benar: 1 sukses, 2 ditolak, `terisi` tetap 5. Wajib ada kontrol negatif (varian salah harus terbukti melanggar kuota) dan uji mutasi `whereColumn`. *Lulus level service: 20/20 run (`PengajuanConcurrencyE01Test`: 2 passed / 19 assertions per run). Kontrol negatif + uji mutasi whereColumn lulus. Lulus versi HTTP (Apache Laragon `http://gradpath.test/public`, BUKAN `php artisan serve`): 5/5 run LULUS lewat `scripts/demo-e01-http.ps1` (2 proses `Start-Job`, start_at UTC bersama; selisih kirim 12-47 ms) — 1x200 + 1x409 `KUOTA_PENUH`, kuota akhir 5/5, tepat 1 disetujui; termasuk variasi aktor dosen-vs-Kaprodi (`hendra@gradpath.test` vs `kaprodi@gradpath.test`).*
- [x] 6.1b Uji E-07: dosen dan Kaprodi memutuskan pengajuan yang sama bersamaan. *Level service; 20/20 lulus; kontrol negatif dan uji mutasi `prosesTolak` lulus (E-07 gagal lalu lulus setelah dikembalikan); mutasi `prosesPersetujuan` (cek status dihapus) juga diuji manual 5/5 run gagal -> dikembalikan. Urutan start proses belum diacak (pada sampel 12 round, P2 selalu menang) — bias urutan, bukan bukti aman.*
- [ ] 6.1c Uji persetujuan bersamaan dengan pembatalan (risiko deadlock). *Belum dikerjakan (tidak sempat); risiko/batasan dicatat jujur di README dan LAPORAN_UAS.md.*
- [ ] 6.2 Edge case: klik ganda, mahasiswa sudah punya pembimbing, dosen tidak ada, kuota sudah penuh sejak awal.
- [ ] 6.3 Uji rollback: simulasikan kegagalan di tengah transaksi; kuota tidak boleh berubah.
- [ ] 6.4 Uji otorisasi antarperan.
- [x] 6.5 Tulis feature test otomatis untuk 6.1-6.4 agar bisa dijalankan ulang. *Constraint DB dipindahkan ke `tests/Feature/DatabaseConstraintTest.php` (DB `gradpath_test` + guard `SELECT DATABASE()`, tiap test transaksi rollback): CHECK 3819 `terisi<=kuota`, 1062 pengajuan aktif ganda, transisi diajukan->ditolak melepas slot, dua pengajuan nonaktif boleh, 1062 pembimbing aktif ganda, rollback bersih. `php artisan test --filter=DatabaseConstraintTest` 6 passed (26 assertions); full suite 75 passed (438 assertions). Cakupan 6.1c/6.2-6.4 belum lengkap.*

## Tahap 7 — Dokumentasi & Presentasi (Hari 6–7)

- [x] 7.1 Rapikan `README.md` (cara instal, menjalankan, dan menguji). *README diperbarui (setup API+klien, akun demo, test, demo E-01 HTTP, skenario demo manual, catatan jujur konkurensi).*
- [x] 7.2 Pastikan `REQUIREMENTS.md`, `ARCHITECTURE.md`, `RULES.md`, `TASKS.md`, dan `prompt.txt` ada di root repo. *Semua ada di root; ditambah `LAPORAN_UAS.md`.*
- [x] 7.3 Siapkan skenario demo edge case (bukan hanya jalur normal). *Skenario demo di README/LAPORAN: setujui Nadia lalu Gilang -> 409 `KUOTA_PENUH` (slot terakhir penuh), plus bukti E-01 HTTP (1x200+1x409, kuota 5/5) dan variasi dosen-vs-Kaprodi.*
- [x] 7.4 Tulis laporan UAS berdasarkan isi repo. *`LAPORAN_UAS.md` ditambahkan (arsitektur, ACID/locking, bukti uji, batasan jujur).*
- [ ] 7.5 Hari cadangan: perbaikan akhir dan latihan presentasi.
