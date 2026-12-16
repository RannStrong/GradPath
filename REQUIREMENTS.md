# REQUIREMENTS.md — GradPath

Sistem kuota & bimbingan tugas akhir (Tema 5, Final Project Vibe Coding).

| Atribut | Nilai |
|---|---|
| Versi dokumen | 1.0 |
| Tanggal | 2026-12-05 |
| Status | Draf kebutuhan; implementasi baru sampai skema database |
| Ruang lingkup | Satu program studi, satu periode akademik aktif |

Dokumen ini adalah sumber acuan kebutuhan. Dokumen ini **tidak** menyatakan
bahwa masalah konkurensi sudah selesai. Implementasi API, transaksi alokasi,
klien, dan uji konkurensi masih menjadi pekerjaan Tahap 4–6.

---

## 1. Tujuan

Menyediakan sistem yang mengatur pengajuan bimbingan tugas akhir dan kuota
dosen secara adil, dengan jaminan bahwa:

1. Jumlah mahasiswa bimbingan aktif seorang dosen tidak pernah melebihi
   kuotanya.
2. Satu mahasiswa hanya memiliki satu pengajuan aktif dan satu pembimbing
   aktif pada satu waktu.
3. Persetujuan yang berjalan bersamaan tidak dapat melampaui kuota, walaupun
   tombol diklik berulang atau beberapa request datang hampir bersamaan.
4. Setiap perubahan kuota terjadi dalam satu transaksi yang utuh; kegagalan di
   tengah proses tidak meninggalkan data parsial.

---

## 2. Aktor dan Hak Akses

| Aktor | Deskripsi |
|---|---|
| Mahasiswa | Pengguna yang mengajukan judul/proposal dan memilih dosen pembimbing. |
| Dosen | Pengguna yang menerima pengajuan dan menjadi pembimbing. Memiliki profil dosen dengan kuota. |
| Kaprodi | Ketua program studi. Memantau seluruh proses dan dapat mengambil keputusan atau tindakan korektif. |

### 2.1 Matriks hak akses

| Aksi | Mahasiswa | Dosen | Kaprodi |
|---|---|---|---|
| Melihat daftar dosen, kuota, dan sisa kuota | Ya | Ya | Ya |
| Membuat pengajuan bimbingan | Ya, atas nama sendiri | Tidak | Tidak |
| Melihat pengajuan milik sendiri | Ya | Tidak relevan | Ya |
| Melihat pengajuan yang ditujukan kepadanya | Tidak | Ya | Ya |
| Melihat seluruh pengajuan | Tidak | Tidak | Ya |
| Menyetujui pengajuan | Tidak | Ya, hanya pengajuan yang ditujukan kepadanya | Ya, pengajuan mana pun |
| Menolak pengajuan | Tidak | Ya, hanya pengajuan yang ditujukan kepadanya | Ya, pengajuan mana pun |
| Membatalkan pengajuan berstatus diajukan | Ya, milik sendiri | Tidak | Tidak |
| Membatalkan pengajuan berstatus disetujui | Tidak | Tidak | Ya |
| Mengubah kuota dosen | Tidak | Tidak | Ya |

| Melihat mahasiswa bimbingan | Ya, milik sendiri | Ya, bimbingannya | Ya, semua |

Aturan tambahan:

- Pengguna yang tidak terautentikasi mendapat HTTP 401.
- Pengguna yang terautentikasi tetapi tidak berwenang mendapat HTTP 403.
- Mahasiswa tidak boleh melihat atau mengubah data mahasiswa lain.
- Dosen tidak boleh melihat pengajuan mahasiswa yang ditujukan ke dosen lain,
  kecuali data agregat yang memang dibuka untuk umum.
- Kaprodi tidak membuat pengajuan atas nama mahasiswa pada versi ini.

---

## 3. Fitur

| Kode | Fitur | Keterangan |
|---|---|---|
| F-01 | Autentikasi dan otorisasi per peran | Login, logout, pembatasan akses berbasis peran mahasiswa/dosen/kaprodi. |
| F-02 | Direktori dosen | Daftar dosen beserta kuota, terisi, dan sisa kuota. |
| F-03 | Pengajuan bimbingan | Mahasiswa mengisi judul dan deskripsi, lalu memilih dosen. Judul dan deskripsi wajib diisi. Unggah dokumen proposal di luar cakupan versi ini. |
| F-04 | Keputusan pengajuan | Dosen tujuan atau Kaprodi menyetujui/menolak; penolakan wajib beralasan. |
| F-05 | Pembatalan pengajuan | Mahasiswa membatalkan pengajuan yang belum diputuskan; Kaprodi membatalkan pengajuan yang sudah disetujui. |
| F-06 | Monitoring bimbingan | Daftar pembimbing aktif dan sisa kuota per dosen. |
| F-07 | Penanganan error | Pesan jelas untuk 401, 403, 404, 409, dan 422. |
| F-08 | Keamanan konkurensi | Persetujuan atomik dan tahan request bersamaan. |
| F-09 | Pengujian yang dapat diulang | Feature test untuk alur normal, edge case, rollback, dan konkurensi. |

Catatan fitur:

- Judul dan deskripsi wajib diisi. Unggah dokumen proposal di luar cakupan
  versi ini.
- Daftar dosen menampilkan sisa kuota sebagai informasi, bukan sebagai dasar
  validasi final.
- Fitur notifikasi, email, dan riwayat audit lengkap belum termasuk versi ini.

---

## 4. Aturan Bisnis

| Kode | Aturan |
|---|---|
| BR-01 | Sistem hanya mengenal tiga peran: mahasiswa, dosen, kaprodi. Peran disimpan pada data pengguna. |
| BR-02 | Setiap dosen memiliki kuota bimbingan. Nilai awal 5 dan dapat diubah Kaprodi. Kuota tidak boleh lebih kecil dari jumlah terisi. |
| BR-03 | Nilai `terisi` adalah jumlah pembimbing aktif yang disetujui, bukan jumlah pengajuan yang masuk. |
| BR-04 | Pengajuan yang masih berstatus diajukan **tidak** mengurangi kuota. Kuota hanya berkurang saat pengajuan disetujui. |
| BR-05 | Seorang mahasiswa hanya boleh memiliki satu pengajuan aktif. Status aktif adalah diajukan dan disetujui. Aturan ini dijaga oleh constraint unik database. |
| BR-06 | Seorang mahasiswa hanya boleh memiliki satu pembimbing aktif. Aturan ini dijaga oleh constraint unik database. |
| BR-07 | Persetujuan hanya boleh terjadi jika `terisi` masih lebih kecil dari `kuota`. Jika kuota sudah penuh, server wajib menolak dengan HTTP 409. |
| BR-08 | Persetujuan dijalankan dalam satu transaksi: kunci/conditional update baris dosen, tambah `terisi`, ubah status pengajuan, dan buat data pembimbing. Jika salah satu langkah gagal, seluruh transaksi dibatalkan. |
| BR-09 | `terisi` bertambah tepat satu kali untuk setiap pengajuan yang disetujui. `terisi` berkurang tepat satu kali jika pengajuan yang sudah disetujui dibatalkan oleh Kaprodi. |
| BR-10 | Satu pengajuan hanya boleh diputuskan satu kali. Permintaan keputusan kedua atas pengajuan yang sudah final ditolak dengan HTTP 409. Status final tidak boleh kembali ke status sebelumnya. |
| BR-11 | Penolakan wajib menyertakan alasan. Penolakan tidak mengubah `terisi`. |
| BR-12 | Mahasiswa hanya boleh membatalkan pengajuannya sendiri yang masih berstatus diajukan. Pembatalan ini tidak mengubah `terisi`. |
| BR-13 | Pembatalan pengajuan yang sudah disetujui hanya boleh dilakukan Kaprodi, wajib beralasan, menurunkan `terisi` satu, dan menonaktifkan data pembimbing dalam transaksi yang sama. |
| BR-14 | Status ditolak dan dibatalkan bersifat final. Mahasiswa boleh membuat pengajuan baru setelah salah satu status tersebut tercapai. |
| BR-15 | Validasi kuota, status, dan kepemilikan data wajib dilakukan di server dan didukung constraint database. Pengecekan di klien hanya untuk pengalaman pengguna dan tidak dianggap validasi final. |
| BR-16 | Kode respons: 401 untuk belum login, 403 untuk tidak berwenang, 404 untuk data tidak ditemukan, 409 untuk konflik kuota/duplikasi/keputusan ganda, 422 untuk data tidak valid. |
| BR-17 | Data mahasiswa hanya boleh diakses mahasiswa tersebut, dosen pembimbingnya, atau Kaprodi. |
| BR-18 | Password, kunci aplikasi, dan isi konfigurasi rahasia tidak boleh muncul di respons API, log, atau dokumentasi. |
| BR-19 | Dalam kondisi request bersamaan, jumlah `terisi` tidak boleh pernah melebihi `kuota`. |
| BR-20 | Klik ganda atau retry pada keputusan yang sama harus menghasilkan satu efek saja (idempoten dari sisi data). |

---

## 5. Siklus Status Pengajuan

Status yang dikenal: **diajukan**, **disetujui**, **ditolak**, **dibatalkan**.

| Status | Arti | Aktif? | Efek kuota | Siapa yang boleh menetapkan |
|---|---|---|---|---|
| diajukan | Pengajuan sudah dikirim dan belum diputuskan. | Ya | Tidak ada | Mahasiswa (saat membuat pengajuan) |
| disetujui | Pengajuan diterima; mahasiswa resmi dibimbing dosen tersebut. | Ya | Bertambah 1 | Dosen tujuan atau Kaprodi |
| ditolak | Pengajuan ditolak dengan alasan. | Tidak | Tidak ada | Dosen tujuan atau Kaprodi |
| dibatalkan | Pengajuan dibatalkan sebelum atau sesudah disetujui. | Tidak | Tidak ada, atau berkurang 1 jika sebelumnya disetujui | Mahasiswa (dari diajukan) atau Kaprodi (dari disetujui) |

Transisi yang diizinkan:

| Dari | Ke | Syarat | Efek |
|---|---|---|---|
| diajukan | disetujui | Kuota masih tersedia; satu transaksi berhasil | `terisi` bertambah 1, pembimbing aktif dibuat, status berubah |
| diajukan | ditolak | Alasan wajib diisi | Status berubah, kuota tetap |
| diajukan | dibatalkan | Oleh mahasiswa pemilik | Status berubah, kuota tetap |
| disetujui | dibatalkan | Oleh Kaprodi, alasan wajib | `terisi` berkurang 1, pembimbing dinonaktifkan |
| ditolak | — | Tidak ada transisi keluar | Terminal |
| dibatalkan | — | Tidak ada transisi keluar | Terminal |

Larangan transisi:

- disetujui tidak boleh kembali menjadi diajukan.
- disetujui tidak boleh berubah menjadi ditolak.
- ditolak tidak boleh berubah menjadi disetujui atau dibatalkan.
- dibatalkan tidak boleh diaktifkan kembali.
- Tidak ada dua keputusan final untuk satu pengajuan.

Status aktif untuk keperluan constraint unik adalah **diajukan** dan
**disetujui**. Status **ditolak** dan **dibatalkan** tidak dihitung aktif,
sehingga mahasiswa dapat mengajukan kembali.

---

## 6. Keputusan Desain

### 6.1 Penyetuju pengajuan

Keputusan:

1. **Dosen tujuan adalah penyetuju utama.** Dosen yang dipilih mahasiswa
   berhak menyetujui atau menolak pengajuan yang ditujukan kepadanya.
2. **Kaprodi dapat menyetujui atau menolak pengajuan mana pun sebagai
   override.** Ini menjaga proses tetap berjalan jika dosen berhalangan dan
   sesuai dengan rumusan TASKS bahwa Dosen/Kaprodi dapat memutuskan.
3. Setiap keputusan mencatat pelaku dan waktu keputusan. Keputusan pertama
   yang tersimpan adalah keputusan final; keputusan berikutnya ditolak.
4. Dosen lain tidak boleh memutuskan pengajuan yang bukan ditujukan kepadanya.
5. Mahasiswa tidak pernah boleh menyetujui pengajuannya sendiri.

Alasan memilih dosen tujuan sebagai penyetuju utama: keputusan bimbingan
paling tepat berada pada dosen yang akan membimbing. Kaprodi disediakan
sebagai jalur override, bukan jalur normal.

### 6.2 Pembatalan pengajuan

Keputusan:

1. **Mahasiswa dapat membatalkan pengajuannya sendiri hanya saat status masih
   diajukan.** Setelah disetujui, mahasiswa tidak boleh membatalkan sendiri
   karena pembatalan akan melepaskan kuota dosen.
2. **Kaprodi dapat membatalkan pengajuan yang sudah disetujui.** Pembatalan
   ini wajib beralasan, menurunkan `terisi`, dan menonaktifkan pembimbing
   dalam satu transaksi. Contoh alasan: mahasiswa cuti, pindah program, atau
   kesalahan alokasi.
3. **Dosen tidak dapat membatalkan pengajuan yang sudah disetujui.** Dosen
   hanya dapat menolak pengajuan yang masih diajukan.
4. Pengajuan yang sudah ditolak tidak dapat dibatalkan; status ditolak sudah
   final. Mahasiswa cukup membuat pengajuan baru.
5. Pembatalan oleh mahasiswa tidak memerlukan alasan wajib, tetapi alasan
   opsional dapat disediakan untuk kebutuhan audit.

Catatan skema: saat ini tabel pengajuan belum memiliki kolom khusus alasan
pembatalan. Jika alasan pembatalan oleh Kaprodi diwajibkan, kolom tersebut
perlu ditambahkan pada Tahap 4. Sampai saat itu, kebutuhan ini belum
terpenuhi oleh skema yang ada.

### 6.3 Kuota

Keputusan:

1. Kuota diperiksa dan diubah pada titik persetujuan, bukan pada saat
   pengajuan dibuat.
2. Pengajuan boleh dibuat walaupun sisa kuota dosen sedang 0 atau 1. UI wajib
   menampilkan peringatan, tetapi penolakan final tetap terjadi di server saat
   persetujuan.
3. `terisi` bertambah hanya ketika pengajuan berubah menjadi disetujui.
4. `terisi` berkurang hanya ketika pengajuan yang sudah disetujui dibatalkan
   oleh Kaprodi.
5. Penolakan dan pembatalan pengajuan yang masih diajukan tidak mengubah
   `terisi`.
6. Kaprodi dapat mengubah kuota, tetapi tidak boleh menurunkannya di bawah
   nilai `terisi` saat ini.

Alasan memilih titik persetujuan: sumber daya yang diperebutkan adalah slot
bimbingan, dan slot baru benar-benar terpakai ketika dosen menyetujui. Dengan
demikian, uji 3 permintaan bersamaan pada sisa 1 slot tetap relevan.

### 6.4 Satu mahasiswa, satu pengajuan aktif

Keputusan:

1. Mahasiswa tidak dapat mengajukan ke beberapa dosen sekaligus.
2. Pengajuan aktif meliputi status diajukan dan disetujui.
3. Setelah pengajuan ditolak atau dibatalkan, mahasiswa dapat mengajukan lagi.
4. Aturan ini ditegakkan oleh constraint unik database, bukan hanya oleh
   pengecekan aplikasi.

### 6.5 Audit keputusan

Keputusan:

1. Setiap keputusan menyimpan pelaku pada kolom `diputuskan_oleh` dan waktu
   pada kolom `diputuskan_pada`.
2. Alasan penolakan disimpan pada kolom `alasan_penolakan`.
3. Data pembimbing yang tidak lagi aktif ditandai dengan `aktif = false` dan
   `selesai_pada`, bukan dihapus, agar jejak bimbingan tetap ada.

---

## 7. Skenario Normal

### N-01 — Mahasiswa mengajukan bimbingan

Kondisi awal: Dosen A memiliki kuota 5 dan terisi 2.

Langkah:

1. Mahasiswa M1 memilih Dosen A.
2. M1 mengisi judul dan deskripsi (unggah dokumen di luar cakupan versi ini).
3. Sistem memvalidasi data dan memastikan M1 belum punya pengajuan aktif.
4. Pengajuan tersimpan dengan status diajukan.

Hasil: `terisi` Dosen A tetap 2. M1 sekarang memiliki satu pengajuan aktif.

### N-02 — Dosen menyetujui pengajuan

Kondisi awal: Pengajuan M1 berstatus diajukan, Dosen A terisi 2 dari kuota 5.

Langkah:

1. Dosen A membuka pengajuan M1.
2. Dosen A menekan setujui.
3. Server menjalankan satu transaksi: memastikan kuota masih tersedia,
   menambah `terisi`, mengubah status menjadi disetujui, dan membuat data
   pembimbing aktif.

Hasil: `terisi` Dosen A menjadi 3. M1 memiliki pembimbing aktif Dosen A.
Status pengajuan menjadi disetujui.

### N-03 — Dosen menolak pengajuan

Kondisi awal: Pengajuan M1 berstatus diajukan.

Langkah:

1. Dosen A menolak dengan alasan yang jelas.
2. Status berubah menjadi ditolak; alasan tersimpan.

Hasil: `terisi` tidak berubah. M1 tidak memiliki pembimbing aktif dan boleh
mengajukan lagi ke dosen lain.

### N-04 — Mahasiswa membatalkan pengajuan yang belum diputuskan

Kondisi awal: Pengajuan M1 berstatus diajukan.

Langkah:

1. M1 membatalkan pengajuannya sendiri.
2. Status berubah menjadi dibatalkan.

Hasil: `terisi` tidak berubah. M1 boleh mengajukan lagi.

### N-05 — Kaprodi membatalkan pengajuan yang sudah disetujui

Kondisi awal: M1 disetujui oleh Dosen A; `terisi` Dosen A = 3.

Langkah:

1. Kaprodi membatalkan pengajuan M1 dengan alasan.
2. Dalam satu transaksi: status menjadi dibatalkan, `terisi` Dosen A
   berkurang menjadi 2, data pembimbing dinonaktifkan dan diisi waktu selesai.

Hasil: Slot Dosen A kembali tersedia. M1 boleh mengajukan lagi.

### N-06 — Kaprodi mengubah kuota

Kondisi awal: Dosen A kuota 5, terisi 4.

Langkah:

1. Kaprodi mengubah kuota menjadi 6.
2. Sistem menerima karena 6 tidak lebih kecil dari terisi 4.

Hasil: sisa kuota menjadi 2. Jika Kaprodi mencoba menurunkan kuota menjadi 3,
sistem menolak dengan HTTP 409 karena lebih kecil dari terisi.

### N-07 — Klik ganda pada tombol setujui

Kondisi awal: Pengajuan M1 berstatus diajukan, kuota tersedia.

Langkah:

1. Dosen menekan setujui dua kali dengan cepat.
2. Request pertama berhasil mengubah status dan menambah `terisi`.
3. Request kedua melihat pengajuan sudah final.

Hasil: hanya satu pembimbing dibuat dan `terisi` hanya bertambah 1. Request
kedua mendapat HTTP 409.

---

## 8. Skenario Ekstrem

### E-01 — Kuota tinggal 1, tiga permintaan persetujuan bersamaan (inti demo)

Kondisi awal:

- Dosen A memiliki kuota 5 dan terisi 4, sehingga sisa 1 slot.
- Mahasiswa M1, M2, dan M3 masing-masing sudah memiliki pengajuan berstatus
  diajukan kepada Dosen A.
- Ketiga permintaan disetujui dikirim hampir bersamaan.

Hasil yang wajib terjadi:

1. Tepat **1** permintaan berhasil dan statusnya menjadi disetujui.
2. Tepat **2** permintaan gagal dengan HTTP 409 dan pesan yang jelas.
3. `terisi` Dosen A berakhir tepat 5 dan tidak pernah melebihi 5.
4. Jumlah pembimbing aktif Dosen A tepat 5.
5. Tidak ada data parsial dari permintaan yang gagal.
6. Server tetap merespons permintaan lain dan tidak macet atau deadlock.
7. Jika terjadi kegagalan di tengah transaksi, seluruh perubahan di request
   tersebut dibatalkan.

Status: **belum diimplementasikan dan belum diuji.** Skenario ini adalah
gerbang utama Tahap 6 dan tidak boleh dinyatakan selesai sebelum feature test
konkurensi lulus.

### E-02 — Mahasiswa mengirim dua pengajuan bersamaan

Kondisi awal: M1 belum punya pengajuan aktif.

Langkah: Dua request pembuatan pengajuan dikirim bersamaan.

Hasil yang wajib: hanya satu pengajuan aktif tersimpan; request kedua ditolak
karena constraint unik pengajuan aktif. Tidak boleh ada dua pengajuan aktif
untuk M1.

### E-03 — Dua keputusan berbeda pada satu pengajuan

Kondisi awal: Pengajuan M1 berstatus diajukan.

Langkah: Dosen A menyetujui dan Kaprodi menolak hampir bersamaan.

Hasil yang wajib: hanya satu keputusan yang berlaku; keputusan kedua ditolak
dengan HTTP 409. Status akhir harus konsisten dengan keputusan yang menang,
dan kuota hanya berubah jika keputusan yang menang adalah disetujui.

### E-04 — Kegagalan di tengah transaksi persetujuan

Kondisi awal: Kuota tersedia.

Langkah: Transaksi berhasil menambah `terisi`, lalu langkah berikutnya gagal
(misalnya pembuatan pembimbing gagal).

Hasil yang wajib: seluruh transaksi rollback; `terisi` kembali seperti semula;
status pengajuan tidak berubah; tidak ada pembimbing setengah jadi.

### E-05 — Kuota sudah penuh sejak awal

Kondisi awal: Dosen A terisi 5 dari kuota 5.

Langkah: Pengajuan baru dibuat, lalu dosen mencoba menyetujui.

Hasil yang wajib: pengajuan boleh tersimpan sebagai diajukan, tetapi
persetujuan selalu ditolak dengan HTTP 409. Mahasiswa dapat membatalkan
pengajuan tersebut dan memilih dosen lain.

### E-06 — Akses lintas peran

Contoh:

- Mahasiswa mencoba menyetujui pengajuan sendiri.
- Dosen B mencoba menyetujui pengajuan untuk Dosen A.
- Mahasiswa mencoba melihat pengajuan mahasiswa lain.

Hasil yang wajib: HTTP 403, tanpa membocorkan detail data yang tidak berhak.

---

## 9. Kebutuhan Non-Fungsional

1. **Integritas data**: operasi yang mengubah kuota, status, dan pembimbing
   harus atomik. Database memakai InnoDB dan constraint `CHECK (terisi <=
   kuota)`, unique pengajuan aktif, dan unique pembimbing aktif.
2. **Ketahanan konkurensi**: dua request atau lebih tidak boleh menghasilkan
   kuota melebihi batas. Ini belum diverifikasi.
3. **Kinerja**: penolakan kuota harus cepat dan tidak menyebabkan server
   menggantung. Tidak boleh ada deadlock permanen.
4. **Keamanan**: autentikasi, otorisasi per peran, validasi input server,
   dan penyembunyian data sensitif.
5. **Keterlacakan**: setiap keputusan mencatat pelaku dan waktu. Perubahan
   kuota oleh Kaprodi sebaiknya dicatat pada tahap implementasi.
6. **Testabilitas**: seluruh skenario kritis harus dapat dijalankan ulang
   sebagai feature test otomatis.
7. **Konsistensi istilah**: status yang dipakai adalah diajukan, disetujui,
   ditolak, dibatalkan.

---

## 10. Kriteria Penerimaan

| Kode | Kriteria |
|---|---|
| AC-01 | Mahasiswa dapat membuat satu pengajuan aktif dengan data yang valid. |
| AC-02 | Pengajuan aktif kedua untuk mahasiswa yang sama ditolak oleh server/database. |
| AC-03 | Persetujuan menambah `terisi` tepat 1 dan membuat pembimbing aktif. |
| AC-04 | Persetujuan saat kuota penuh ditolak dengan HTTP 409. |
| AC-05 | Penolakan dan pembatalan pengajuan diajukan tidak mengubah `terisi`. |
| AC-06 | Pembatalan pengajuan disetujui oleh Kaprodi menurunkan `terisi` dan menonaktifkan pembimbing. |
| AC-07 | Kegagalan di tengah transaksi tidak meninggalkan perubahan parsial. |
| AC-08 | Uji 3 permintaan bersamaan pada sisa 1 slot menghasilkan 1 sukses dan 2 ditolak, dengan `terisi` tetap 5. |
| AC-09 | Otorisasi antarperan menolak akses yang tidak berhak dengan HTTP 403. |
| AC-10 | Seluruh skenario kritis tersedia sebagai feature test yang dapat dijalankan ulang. |

Status kriteria:

- AC-01, AC-03, dan AC-05 didukung oleh skema, tetapi belum diuji melalui API.
- AC-02 sudah terbukti pada level database: pengajuan aktif kedua ditolak oleh
  unique index.
- AC-04, AC-06, AC-07, AC-08, AC-09, dan AC-10 belum terpenuhi.

---

## 11. Di Luar Cakupan

1. Antarmuka klien dan REST API (dikerjakan Tahap 4–5).
2. Notifikasi email, WhatsApp, atau push.
3. Pemindaian virus untuk dokumen proposal.
4. Multi-program studi dan multi-kampus.
5. Peran admin terpisah.
6. Penjadwalan sidang, penilaian, dan bimbingan harian.
7. Riwayat audit lengkap setiap perubahan kuota.
8. Pengelolaan periode akademik berganda; versi ini mengasumsikan satu
   periode aktif.

---

## 12. Pemetaan ke Skema yang Ada

| Kebutuhan | Dukungan saat ini |
|---|---|
| Peran pengguna | Kolom `users.role` dengan nilai mahasiswa, dosen, kaprodi. |
| Profil dosen dan kuota | Tabel `dosens` dengan `kuota` (default 5) dan `terisi`. |
| Batas kuota | Constraint `CHECK (terisi <= kuota)` pada tabel `dosens`. |
| Pengajuan dan status | Tabel `pengajuans` dengan status diajukan, disetujui, ditolak, dibatalkan. |
| Satu pengajuan aktif per mahasiswa | Generated column `mahasiswa_aktif_id` dan unique index pada `pengajuans`. |
| Satu pembimbing aktif per mahasiswa | Generated column `mahasiswa_aktif_id` dan unique index pada `pembimbings`. |
| Jejak keputusan | Kolom `diputuskan_oleh`, `diputuskan_pada`, dan `alasan_penolakan` pada `pengajuans`. |
| Jejak pembimbing | Kolom `aktif`, `mulai_pada`, dan `selesai_pada` pada `pembimbings`. |
| Alasan pembatalan oleh Kaprodi | **Belum ada kolom khusus.** Perlu ditambahkan pada Tahap 4 jika diwajibkan. |
| Riwayat perubahan kuota | **Belum ada tabel riwayat.** Di luar cakupan versi ini. |

---

## 13. Status Implementasi dan Gerbang Konkurensi

Sudah ada:

- Skema database dan model untuk pengguna, dosen, pengajuan, dan pembimbing.
- Constraint kuota, unique pengajuan aktif, dan unique pembimbing aktif.
- Verifikasi constraint otomatis (feature test) dan verifikasi manual: penolakan
  duplikat dan pelanggaran kuota bekerja pada level database.
- Endpoint REST API dan autentikasi berbasis token (Sanctum).
- Transaksi persetujuan memakai conditional update dan penguncian baris.
- Endpoint pembatalan (mahasiswa dan Kaprodi) serta endpoint perubahan kuota
  oleh Kaprodi (`PATCH /api/dosens/{dosen}/kuota`).
- Klien React/Vite untuk Mahasiswa, Dosen, dan Kaprodi.
- Feature test otomatis untuk skenario fungsional, constraint, dan konkurensi
  yang sudah dikerjakan (E-01, E-07), termasuk uji mutasi. Test terbaru:
  `php artisan test` 82 passed (471 assertions).
- Ubah kuota Kaprodi sudah tersedia di service/endpoint/UI, dengan test fungsional
  lulus dan uji mutasi guard.

Belum ada / di luar cakupan versi ini:

- Pendaftaran akun dan manajemen pengguna; akun berasal dari seeder.
- Unggah dokumen proposal.
- Riwayat perubahan kuota dan audit lengkap.
- Uji konkurensi untuk perubahan kuota oleh Kaprodi, 6.1c, retry deadlock
  paralel, dan sebagian skenario 6.2-6.4.

Gerbang/bukti terkini:

- E-01 lulus level service (20/20) dan HTTP Apache (5/5): 1 sukses, 2 penolakan
  409 `KUOTA_PENUH`, `terisi` tetap 5.
- E-07 lulus level service (20/20) dengan catatan bias urutan start.
- Rollback dibuktikan feature test (termasuk `DatabaseConstraintTest`).
- Perubahan kuota oleh Kaprodi sudah tersedia di service/endpoint/UI, dengan
  test fungsional lulus dan uji mutasi guard. **Konkurensi ubah kuota belum diuji**
  (tidak ada uji konkurensi baru; tidak dinyatakan terbukti).
- Test fungsional level HTTP/service mencakup: sukses 5->6, N-06 (terisi 4 turun
  ke 3 => 409 KUOTA_DI_BAWAH_TERISI dan kuota tidak berubah), turun ke 4
  (==terisi) berhasil, dosen 403, mahasiswa 403, tanpa token 401, nilai tidak
  valid 422.

Masalah konkurensi **belum boleh dinyatakan selesai sepenuhnya** karena sisa
batasan di atas masih terbuka; sebutkan apa adanya dalam laporan, presentasi,
dan dokumentasi lain.
