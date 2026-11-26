

**PRODUCT REQUIREMENTS DOCUMENT (PRD)**

**URBAN GUARD**

Sistem Informasi Kinerja Satpam 

Proyek awal: Casa Nawasena  \|  RBK Land – PT Rancang Bangun Sedaya

| Dokumen ID | PRD-UG-2026-V1.1 |
| :---- | :---- |
| **Versi / status** | 1.1.0 / Draf untuk review tim developer |
| **Tanggal** | 25 November 2026 |
| **Klasifikasi** | Internal Terbatas (Confidential) |
| **Pemilik dokumen** | M. Aditia Firdaus, General Manager RBK Land (Product Owner) |
| **Target audiens** | Lead Developer, Software Engineer, UI/UX, QA, Product Owner |
| **Sumber aturan** | SE Peraturan Kerja Satpam Casa Nawasena (FINAL v2, berlaku 19 Nov 2026), Buku Panduan Harian Satpam, dan keputusan manajemen s.d. 25 Nov 2026 |

# **1\. Informasi Dokumen**

## **1.1 Riwayat Perubahan**

| Versi | Tanggal | Penulis | Catatan |
| :---: | ----- | ----- | ----- |
| 1.0.0 | 25/11/2026 | Product Owner | Draf awal PRD berdasarkan SOP satpam yang berlaku dan hasil evaluasi minggu pertama. |
| 1.1.0 | 25/11/2026 | Product Owner | v1.0 difokuskan pada patroli (paket, buka pintu kamar, dan laporan kejadian dipindah ke backlog v1.1); foto tampak depan setiap unit; cek kehadiran acak. |

## **1.2 Konvensi Dokumen**

* ID rujukan: **FR** (kebutuhan fungsional), **NFR** (non-fungsional), **BR** (aturan bisnis), **UC** (use case), **T** (katalog temuan/pelanggaran), **D** (keputusan desain), **TC** (kasus uji), **RSK** (risiko).

* Prioritas MoSCoW: **Must**, **Should**, **Could**. Item Could tidak dikerjakan pada v1.0.

* PRD ini menjelaskan **apa** yang harus dibangun dan **aturan** yang harus ditegakkan. Pilihan teknologi, skema database rinci, rute, dan arsitektur diserahkan kepada tim developer (D-09), dengan syarat minimum di Bab 11\.

* Butir yang ditandai **Backlog v1.1** tidak dikerjakan pada v1.0, tetapi ID-nya dipertahankan.

* Angka yang ditandai **(usulan)** belum diatur di SOP tertulis. Angka itu tetap dipakai sebagai nilai awal, tetapi wajib dapat diubah di Pengaturan, dan menunggu konfirmasi Product Owner (Bab 15).

# **2\. Pendahuluan**

## **2.1 Latar Belakang**

Sejak 19 November 2026, satpam Casa Nawasena bekerja dengan sistem baru: Pos 2 dijaga penuh, kedua pos berpatroli di areanya masing-masing, laporan dikirim 4 kali sehari, dan serah terima dilakukan lewat WhatsApp. Semuanya dijalankan melalui grup WhatsApp "Urban Guard".

Evaluasi minggu pertama menunjukkan bahwa masalah utamanya ada pada **kepatuhan**, bukan pada aturan. WhatsApp tidak bisa memaksakan urutan kerja. Temuan dari evaluasi:

* Patroli hanya 3–5 menit, sehingga perimeter luar tidak benar-benar dikelilingi.

* Petugas baru tidak pernah membalas "DITERIMA" saat serah terima.

* Format laporan yang sudah disematkan (pin) tidak dipakai.

* Pos 2 berpatroli tanpa menunggu laporan Pos 1, sehingga kedua pos berisiko kosong bersamaan.

* Ada foto yang dicurigai foto ulang atau foto lama.

* Manajemen harus membaca chat satu per satu untuk menilai kinerja. Proses ini lambat, subjektif, dan rawan terlewat.

## **2.2 Tujuan Produk**

Urban Guard adalah aplikasi web yang dipakai satpam di HP masing-masing dan dipakai manajemen di laptop atau HP. Prinsip utamanya: **aturan ditegakkan oleh desain aplikasi**, bukan oleh pengawasan manual. Tujuannya:

1. **Memastikan urutan kerja diikuti.** Contoh: patroli hanya bisa dimulai setelah disetujui pos lain, laporan tidak bisa dikirim tanpa foto titik wajib, dan petugas tidak bisa absen pulang sebelum pengganti menyelesaikan patroli awal.

2. **Menghasilkan bukti yang tidak bisa dipalsukan dengan mudah.** Foto diambil langsung dari kamera di dalam aplikasi dan diberi cap waktu server.

3. **Menghitung penilaian kinerja secara otomatis.** Setiap ketidaksesuaian langsung menjadi temuan yang mengurangi poin, dan pengecualian tercatat transparan.

4. **Tetap sederhana untuk satpam.** Satu halaman utama, tombol besar sesuai jam dan status, dan hampir tanpa mengetik.

5. **v1.0 berfokus pada patroli dan kehadiran.** Modul operasional lain (paket, buka pintu kamar, kejadian) menyusul di v1.1.

## **2.3 Ruang Lingkup**

| Dalam lingkup (v1.0) | Di luar lingkup (v1.0) |
| ----- | ----- |
| Akun, peran, dan perangkat terdaftar | Instruksi khusus dari backoffice/manajemen (tetap lewat WhatsApp, D-03) |
| Jadwal shift dan pos bulanan | Komunikasi darurat (tetap lewat WhatsApp dan telepon) |
| Absensi dengan swafoto \+ lokasi | Buku tamu digital dan pencatatan driver online (D-10) |
| Izin keluar pos dengan persetujuan pos lain | Akses penghuni, notifikasi paket ke penghuni, integrasi UrbanStyle |
| Patroli dengan foto titik wajib dari kamera | Titik patroli berbasis QR/NFC (D-04) |
| Laporan AWAL / AREA / AKHIR & SERAH TERIMA | Integrasi CCTV |
| Cek kehadiran acak | Buku paket digital (backlog v1.1) |
| Foto tampak depan setiap unit dan pencarian foto per unit | Log buka pintu kamar dan laporan kejadian (backlog v1.1) |
| Temuan otomatis dan manual, klarifikasi, pengecualian | Aplikasi native di Play Store/App Store |
| Penilaian bulanan, kategori, dan pencatatan SP | Penggajian dan pemotongan gaji otomatis |
| Dashboard manajemen dan pengaturan | Notifikasi WhatsApp otomatis |

## **2.4 Glosarium**

| Istilah | Definisi |
| ----- | ----- |
| Pos 1 | Gerbang utama. Dijaga petugas Shift Pagi (P) dan Shift Malam (M). |
| Pos 2 | Akses dari arah makam/warga. Dijaga petugas Long Shift (L). |
| Slot laporan | Kewajiban laporan pada jam lapor tertentu (08.00, 14.00, 20.00, 02.00) untuk petugas tertentu. |
| Izin keluar pos | Permintaan meninggalkan pos (patroli, membantu penghuni, toilet/ibadah) yang harus disetujui petugas lain yang sedang standby. |
| Titik foto wajib | Lokasi yang wajib difoto setiap patroli, termasuk tampak depan setiap unit di area pos. Pos 1: 13 titik, Pos 2: 13 titik. |
| Temuan | Catatan ketidaksesuaian terhadap aturan yang mengurangi poin. Dibuat otomatis oleh sistem atau manual oleh admin. |
| Pengecualian | Keputusan Superadmin membatalkan atau mengurangi poin temuan karena alasan yang dapat diterima. |
| Klarifikasi | Penjelasan tertulis dan bukti dari satpam atas temuan yang menimpanya. |
| Cek kehadiran | Perintah absen mendadak (dipicu Admin atau dijadwalkan acak oleh sistem) yang wajib direspons satpam dengan swafoto dan lokasi dalam batas waktu. |
| Perangkat terdaftar | HP pribadi satpam yang terikat ke akunnya. Satu akun hanya aktif di satu perangkat. |

# **3\. Pengguna dan Hak Akses**

| Peran | Siapa | Tanggung jawab di sistem |
| ----- | ----- | ----- |
| Superadmin | General Manager (M. Aditia Firdaus) | Semua akses. Satu-satunya yang dapat **menyetujui pengecualian**, menutup penilaian bulanan, mencatat SP, dan mengubah aturan poin. |
| Admin | Kepala Pengelolaan, Admin Casa | Memantau, mengelola jadwal, memicu dan mengatur cek kehadiran, mengunggah temuan manual, meninjau absen di luar area, **mengusulkan** pengecualian. |
| Satpam | 5 personel Casa Nawasena | Absen, merespons cek kehadiran, izin dan patroli, laporan, serah terima, melihat temuan sendiri dan mengajukan klarifikasi. |

| Fitur | Satpam | Admin | Superadmin |
| ----- | ----- | ----- | ----- |
| Absen, izin keluar pos, patroli, laporan, serah terima | Ya (diri sendiri) | Lihat | Lihat |
| Cek kehadiran | Merespons | Memicu, atur jadwal acak | Memicu, atur jadwal acak |
| Pencarian foto per unit | – | Ya | Ya |
| Jadwal shift | Lihat jadwal sendiri | Kelola | Kelola |
| Temuan manual | – | Buat | Buat |
| Klarifikasi temuan | Ajukan | Lihat, beri catatan | Putuskan |
| Pengecualian poin | – | Usulkan | Setujui / tolak |
| Penilaian bulanan | Lihat milik sendiri | Lihat semua | Tutup buku, cetak |
| Pencatatan SP | Lihat milik sendiri | Lihat | Kelola |
| Pengguna, perangkat, pengaturan, katalog temuan | – | – | Kelola |

*Hak akses ditegakkan di server. Menyembunyikan tombol di tampilan tidak dianggap sebagai pengamanan.*

# **4\. Prinsip Desain**

1. **Satu halaman utama untuk satpam.** Beranda menampilkan status saat ini dan **tombol besar yang muncul sesuai jam dan status**, misalnya "Absen Masuk", "Minta Izin Patroli", "Setujui Izin Pos 1", "Serah Terima". Tidak ada menu bertingkat.

2. **Hampir tanpa mengetik.** Isian berupa pilihan, centang, dan foto. Satu-satunya isian teks wajib adalah **narasi saat ada temuan**, kendala, kejadian, atau catatan serah terima yang tidak cocok.

3. **Urutan kerja dikunci oleh sistem.** Langkah berikutnya baru terbuka setelah langkah sebelumnya selesai. Contoh di bagian ini: BR-06, BR-12, BR-13.

4. **Bukti dibuat oleh sistem.** Foto hanya dari kamera di dalam aplikasi, bertanda air nama, pos, dan waktu. Waktu yang berlaku adalah waktu server.

5. **Otomatis, tapi tetap adil.** Pelanggaran yang bisa dideteksi langsung menjadi temuan. Satpam selalu bisa mengajukan klarifikasi, dan setiap pengecualian wajib beralasan serta tercatat.

6. **Bahasa sederhana.** Semua label memakai istilah yang sama dengan Buku Panduan Harian (LAPORAN AWAL, LAPORAN AREA, LAPORAN AKHIR & SERAH TERIMA, DITERIMA, BUKA PINTU KAMAR).

# **5\. Proses Bisnis dan Alur**

## **5.1 Shift, Pos, dan Area**

| Kode | Shift | Jam | Pos | Laporan wajib |
| :---: | ----- | ----- | ----- | ----- |
| P | Pagi | 08.00–20.00 | Pos 1 | AWAL 08.00 · AREA 14.00 · AKHIR 20.00 |
| M | Malam | 20.00–08.00 | Pos 1 | AWAL 20.00 · AREA 02.00 · AKHIR 08.00 |
| L | Long Shift | 08.00–08.00 (24 jam) | Pos 2 | AWAL 08.00 · AREA 14.00, 20.00, 02.00 · AKHIR 08.00 |
| OFF | Libur | – | – | – |

| Pos | Area tanggung jawab dan titik foto wajib |
| ----- | ----- |
| Pos 1 | Area: gerbang masuk dan Pos 1, taman, communal parking (parkir di bawah commercial), perimeter luar dan dalam unit A1–A6, B7, B8, B9, B1. Titik foto wajib (13): (1) swafoto berseragam di gerbang, (2) perimeter luar, (3) communal parking, (4–13) tampak depan unit A1, A2, A3, A4, A5, A6, B7, B8, B9, B1. |
| Pos 2 | Area: akses dari arah makam/warga, perimeter luar dan dalam unit B10, B11, B12, B12A, B14, C15–C18, area kolam, commercial area (Warung Casa dan kantor). Titik foto wajib (13): (1) swafoto berseragam di akses makam/warga, (2) perimeter luar, (3) area kolam, (4) commercial area (Warung Casa dan kantor), (5–13) tampak depan unit B10, B11, B12, B12A, B14, C15, C16, C17, C18. |

*Foto perimeter dalam digantikan oleh foto tampak depan setiap unit. Tujuannya: merekam kondisi terakhir setiap unit pada jam patroli dan mempersempit rentang pencarian rekaman CCTV ketika dibutuhkan.*

## **5.2 Alur Harian Satu Shift (contoh: Shift Pagi, Pos 1\)**

| Jam | Yang terjadi di aplikasi |
| ----- | ----- |
| 07.50 | Petugas Pagi menekan **Absen Masuk**: swafoto dari kamera dan lokasi GPS tercatat. |
| 07.50–08.00 | Petugas Malam mengisi **LAPORAN AKHIR & SERAH TERIMA** (jumlah paket dan pintu kamar diisi angka, ditambah foto rak paket). Petugas Pagi mengecek lalu menekan **DITERIMA**, atau **DITERIMA DENGAN CATATAN** disertai narasi. |
| 08.00 | Petugas Pagi menekan **Minta Izin Patroli**. Petugas yang sedang standby (di sini petugas Malam yang masih di pos) menekan **Setuju – saya standby**. Tombol **Mulai Patroli** terbuka. |
| 08.00–08.30 | Patroli: timer berjalan, checklist 13 titik foto wajib (termasuk tampak depan 10 unit sesuai urutan rute). Jika ada temuan, petugas menambah foto dan menulis narasi. Patroli selesai menghasilkan **LAPORAN AWAL**. |
| Setelah AWAL masuk | Tombol **Absen Pulang** petugas Malam terbuka. |
| Siang | Petugas berjaga di pos. Untuk meninggalkan pos (membantu penghuni, toilet/ibadah), petugas memakai **Izin Keluar Pos**. Sewaktu-waktu bisa muncul **CEK KEHADIRAN** yang wajib direspons dengan swafoto dalam 10 menit. |
| 14.00 | Pos 1 meminta izin lebih dulu (disetujui Pos 2), lalu patroli, lalu **LAPORAN AREA**. Setelah itu tombol izin di Pos 2 terbuka. |
| 19.50–20.00 | Petugas Malam absen masuk. Petugas Pagi mengirim **LAPORAN AKHIR & SERAH TERIMA**, lalu menunggu konfirmasi DITERIMA dan LAPORAN AWAL petugas Malam, kemudian **Absen Pulang**. |

## **5.3 Alur Izin Keluar Pos**

1. Petugas A menekan **Minta Izin** dan memilih jenisnya: Patroli, Bantu Penghuni, atau Toilet/Ibadah.

2. Sistem mengecek: ada petugas lain yang bertugas dan berstatus **Standby** (BR-06). Kalau tidak ada, tombol nonaktif dengan pesan "Tunggu rekan kembali ke pos".

3. Notifikasi dikirim ke petugas standby. Petugas itu menekan **Setuju – saya standby**. Status A berubah menjadi Patroli atau Di Luar Pos, dan status B dikunci sebagai Standby sampai A kembali.

4. Jika dalam 10 menit tidak disetujui, sistem memberi tahu Admin (BR-07). A tetap di pos dan dapat membatalkan atau mengulang permintaan.

5. A menyelesaikan tugasnya. Patroli selesai saat laporan terkirim; izin lain selesai saat A menekan **Kembali ke Pos**. Status A kembali menjadi Standby.

## **5.4 Alur Temuan, Klarifikasi, dan Pengecualian**

1. Temuan dibuat **otomatis** oleh sistem (katalog Bab 8\) atau **manual** oleh Admin/Superadmin dengan bukti.

2. Poin langsung berkurang dan satpam menerima notifikasi.

3. Satpam dapat mengajukan **klarifikasi** (narasi wajib \+ bukti opsional) paling lambat 3 hari.

4. Admin dapat memberi catatan atau **mengusulkan** pengecualian.

5. Superadmin memutuskan: **tetap**, **kurangi poin**, atau **batalkan**, dengan alasan wajib. Semua keputusan tercatat di jejak audit.

6. Pada akhir bulan, Superadmin menutup buku penilaian. Setelah ditutup, temuan bulan itu terkunci.

# **6\. Kebutuhan Fungsional**

## **6.1 Akun, Perangkat, dan Jadwal**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-01 | Login satpam dengan username dan PIN 6 digit. Sesi tetap aktif di perangkat terdaftar sampai 30 hari, dan PIN diminta ulang saat aplikasi dibuka setelah idle 12 jam. | Satpam | Must |
| FR-02 | Satu akun satpam hanya aktif di satu perangkat (perangkat terdaftar). Login dari perangkat lain ditolak sampai Superadmin mereset perangkat. | Sistem | Must |
| FR-03 | Login Admin/Superadmin dengan username, password, dan PIN. | Admin | Must |
| FR-04 | Kelola akun, peran, reset PIN, dan reset perangkat. | Superadmin | Must |
| FR-05 | Input jadwal bulanan berupa kode L/P/M/OFF per orang per tanggal, termasuk impor dari template Excel. Pos ditetapkan otomatis (L → Pos 2, P/M → Pos 1). | Admin | Must |
| FR-06 | Ubah jadwal per tanggal (tukar shift, izin, sakit) dengan alasan wajib. | Admin | Must |
| FR-07 | Peringatan jika suatu tanggal tidak berisi tepat 1 L, 1 P, dan 1 M. | Sistem | Should |

## **6.2 Absensi**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-08 | Absen masuk dan pulang dengan swafoto dari kamera di dalam aplikasi, lokasi GPS, dan waktu server. | Satpam | Must |
| FR-09 | Absen di luar radius area (default 150 m) tetap tercatat, diberi tanda "di luar area", dan masuk antrean tinjauan Admin. | Sistem | Must |
| FR-10 | Absen pulang terkunci sampai serah terima dikonfirmasi DITERIMA dan LAPORAN AWAL petugas pengganti masuk. | Sistem | Must |
| FR-11 | Jika petugas belum absen masuk 30 menit setelah jam mulai shift, sistem memberi tahu Admin dan petugas yang sedang menunggu digantikan. | Sistem | Must |

## **6.3 Izin Keluar Pos dan Patroli**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-12 | Status setiap petugas yang bertugas tampil real-time: Standby, Patroli, atau Di Luar Pos. | Sistem | Must |
| FR-13 | Permintaan izin keluar pos (Patroli, Bantu Penghuni, Toilet/Ibadah) yang wajib disetujui petugas lain berstatus Standby. | Satpam | Must |
| FR-14 | Batas waktu persetujuan 10 menit, lalu notifikasi ke Admin. Permintaan dapat dibatalkan. | Sistem | Must |
| FR-15 | Permintaan izin tidak dapat dibuat jika tidak ada petugas lain berstatus Standby (kedua pos tidak boleh kosong). | Sistem | Must |
| FR-16 | Urutan patroli pukul 14.00 dan 02.00: Pos 2 baru dapat meminta izin patroli setelah laporan patroli Pos 1 untuk slot tersebut masuk, atau setelah 30 menit lewat dari jam lapor. | Sistem | Must |
| FR-17 | Layar patroli: timer berjalan, checklist titik foto wajib sesuai pos, termasuk **tampak depan setiap unit** yang ditampilkan sesuai urutan rute patroli. Kamera di dalam aplikasi; setiap foto bertanda air (nama, pos, titik/kode unit, tanggal-jam). Patroli tidak dapat diselesaikan sebelum semua titik dan unit terfoto. | Satpam | Must |
| FR-18 | Pilihan kondisi AMAN / ADA TEMUAN. Jika ADA TEMUAN: wajib minimal 1 foto tambahan dan **narasi** (minimal 20 karakter) tentang apa, di mana, dan tindakan yang sudah diambil. | Satpam | Must |
| FR-19 | Pengingat (notifikasi) 15 menit sebelum jam lapor. | Sistem | Should |
| FR-20 | Pengingat tutup gerbang tampil di layar mulai patroli Pos 1 pada pukul 14.00 dan 02.00. | Sistem | Should |

## **6.4 Laporan dan Serah Terima**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-21 | Slot laporan dibuat otomatis dari jadwal: P dan M masing-masing 3 slot, L 5 slot. | Sistem | Must |
| FR-22 | LAPORAN AWAL dan AREA terbentuk dari patroli. Isinya: kondisi, lampu mati, kelengkapan perlengkapan pos (khusus AWAL), dan jumlah paket belum diambil (diisi angka). | Sistem | Must |
| FR-23 | Status slot otomatis: Tepat waktu (paling lambat jam lapor \+ 60 menit), Terlambat, atau Tidak dikirim. | Sistem | Must |
| FR-24 | Laporan bersifat final setelah dikirim. Koreksi hanya berupa **catatan tambahan** bertanda waktu, tanpa mengubah isi asli. | Satpam | Must |
| FR-25 | Tombol **Lapor Kendala** (HP mati, sedang menangani kejadian, dll.) dengan narasi wajib. Kendala tercatat sebagai pendukung klarifikasi, tetapi tidak otomatis menghapus temuan. | Satpam | Must |
| FR-26 | Form LAPORAN AKHIR & SERAH TERIMA: perlengkapan pos, kejadian, pesan untuk petugas baru, jumlah paket masuk/diambil/sisa dan jumlah pintu kamar yang dibukakan (diisi angka), dan foto rak paket (khusus Pos 1). | Satpam | Must |
| FR-27 | Petugas baru mengonfirmasi **DITERIMA** atau **DITERIMA DENGAN CATATAN** (narasi wajib). Setelah dikonfirmasi, tanggung jawab berpindah ke petugas baru. | Satpam | Must |
| FR-28 | Jika serah terima belum dikonfirmasi 15 menit setelah dikirim, petugas baru diingatkan dan temuan T-04 dibuat. | Sistem | Must |

## **6.5 Paket, Buka Pintu Kamar, dan Kejadian (Backlog v1.1)**

*Modul ini tidak dikerjakan pada v1.0. Selama itu, paket tetap dicatat di Buku Paket kertas, dan buka pintu serta kejadian tetap dilaporkan lewat WhatsApp sesuai SOP.*

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-29 | Terima paket (Pos 1): foto label dari kamera, pilih unit/kamar, nama penerima, ekspedisi, kondisi Baik/Rusak (Rusak wajib foto tambahan). Nomor urut dibuat otomatis untuk ditulis di paket. | Satpam | Backlog |
| FR-30 | Serahkan paket: pilih paket, pengambil (pemilik atau wakil), nama pengambil, foto bukti pesan WhatsApp pemilik jika diwakilkan, dan tanda tangan di layar. | Satpam | Backlog |
| FR-31 | Daftar paket di rak beserta umurnya. Paket lebih dari 6 hari memicu notifikasi ke Admin. Paket lebih dari 14 hari dapat diberi status "Diserahkan ke manajemen". | Sistem | Backlog |
| FR-32 | Log BUKA PINTU KAMAR: nomor kamar (format seperti A4-101), nama penghuni, alasan, centang "identitas sudah dicocokkan"; jam otomatis. | Satpam | Backlog |
| FR-33 | Lapor kejadian: jenis, lokasi, narasi kronologi, tindakan yang sudah dilakukan, foto/video, dan pilihan butuh bantuan. Notifikasi segera ke Admin dan Superadmin. Aplikasi menampilkan pengingat untuk **menelepon** manajemen pada kejadian serius. | Satpam | Backlog |

## **6.6 Temuan, Klarifikasi, dan Pengecualian**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-34 | Mesin temuan otomatis sesuai katalog Bab 8\. Temuan dibuat begitu pelanggaran terdeteksi. | Sistem | Must |
| FR-35 | Temuan manual: Admin/Superadmin memilih jenis dari katalog, memilih satpam dan tanggal, menulis narasi, dan **wajib mengunggah bukti** (foto, tangkapan layar WhatsApp, potongan CCTV). Poin dihitung otomatis dari katalog. | Admin | Must |
| FR-36 | Satpam melihat daftar temuannya dan mengajukan klarifikasi (narasi wajib, bukti opsional) paling lambat 3 hari sejak temuan dibuat. | Satpam | Must |
| FR-37 | Pengecualian: Admin hanya dapat mengusulkan; Superadmin memutuskan Tetap / Kurangi poin / Batalkan, dengan alasan wajib. | Superadmin | Must |
| FR-38 | Jejak audit untuk setiap pembuatan, perubahan, dan keputusan temuan (siapa, kapan, nilai sebelum dan sesudah, alasan). Jejak audit tidak dapat dihapus. | Sistem | Must |

## **6.7 Penilaian Kinerja dan Sanksi**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-39 | Skor bulanan otomatis per satpam: 5 aspek (A–E) mulai dari bobot penuh, dikurangi poin temuan, minimum 0 per aspek. Total, kategori, dan peringkat ditampilkan. | Sistem | Must |
| FR-40 | Superadmin menutup buku penilaian bulanan. Setelah ditutup, temuan dan skor bulan itu terkunci. | Superadmin | Must |
| FR-41 | Cetak Kartu Penilaian Bulanan per satpam (PDF) dan pengumuman "Satpam Terbaik Bulan Ini". | Superadmin | Should |
| FR-42 | Rekomendasi sanksi otomatis sesuai tangga sanksi (BR-19). Keputusan dan pencatatan SP tetap manual: nomor, tanggal, tingkat, dan unggah surat bertanda tangan. Masa berlaku 6 bulan dihitung otomatis. | Superadmin | Should |

## **6.8 Dashboard, Notifikasi, dan Pengaturan**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-43 | Dashboard langsung: status kedua pos, siapa yang bertugas, status slot laporan hari ini, izin yang menunggu, dan cek kehadiran yang sedang berjalan. | Admin | Must |
| FR-44 | Antrean tinjauan: absen di luar area, klarifikasi, usulan pengecualian, dan izin yang kedaluwarsa. | Admin | Must |
| FR-45 | Riwayat dan pencarian: absen, cek kehadiran, patroli beserta foto, laporan, serah terima. Filter per tanggal, satpam, dan pos. | Admin | Must |
| FR-46 | Rekap per satpam dan periode, dapat diekspor ke Excel. | Admin | Should |
| FR-47 | Notifikasi push di HP (aplikasi web terpasang) untuk satpam dan admin. | Sistem | Must |
| FR-48 | Pengaturan: koordinat dan radius area, titik foto per pos (termasuk daftar unit dan urutan rute patroli), jam lapor, batas waktu (laporan, izin, serah terima, cek kehadiran), jadwal cek kehadiran acak, katalog temuan dan poin. | Superadmin | Must |
| FR-49 | Mode sinyal lemah: isian dan foto disimpan di HP dan dikirim otomatis saat sinyal kembali, ditandai "tertunda" beserta selisih waktunya. | Sistem | Should |
| FR-50 | Data dirancang multi-proyek (Casa Nawasena, SSV, Lumina). Pada v1.0 hanya Casa Nawasena yang aktif. | Sistem | Must |
| FR-51 | Pencarian foto per unit: Admin memilih kode unit dan rentang tanggal, lalu sistem menampilkan semua foto tampak depan unit itu secara berurutan beserta jam pengambilannya, sebagai acuan pencarian rekaman CCTV. | Admin | Must |

## **6.9 Cek Kehadiran Acak**

| ID | Kebutuhan | Aktor | Prio |
| :---: | ----- | ----- | :---: |
| FR-52 | Admin dapat memicu cek kehadiran secara manual untuk satu atau semua petugas yang sedang bertugas, atau mengatur jadwal acak (jumlah per shift dan rentang jam). Waktu tepatnya diacak sistem dan tidak terlihat oleh satpam. | Admin | Must |
| FR-53 | Saat cek kehadiran aktif, satpam menerima notifikasi push dan layar penuh "CEK KEHADIRAN" yang menimpa layar lain setiap kali aplikasi dibuka. Satpam wajib merespons dengan swafoto dari kamera dalam aplikasi \+ lokasi GPS dalam batas waktu (default 10 menit). | Satpam | Must |
| FR-54 | Respons tercatat dengan waktu server, jarak dari titik pusat, dan lama respons. Tidak merespons dalam batas waktu menghasilkan temuan T-20. Respons di luar radius ditandai untuk ditinjau. | Sistem | Must |
| FR-55 | Riwayat dan statistik cek kehadiran per satpam: jumlah, rata-rata waktu respons, dan yang terlewat. | Admin | Should |

# **7\. Aturan Bisnis**

| ID | Aturan |
| :---: | ----- |
| BR-01 | Pos ditentukan oleh kode shift: L → Pos 2, P dan M → Pos 1\. Setiap saat ada 1 petugas di Pos 1 dan 1 petugas di Pos 2\. |
| BR-02 | Jam wajib datang adalah 10 menit sebelum shift (07.50 dan 19.50). Tombol absen masuk terbuka 60 menit sebelum jam shift. Absen setelah jam wajib datang tercatat sebagai terlambat. |
| BR-03 | Terlambat sampai 15 menit dari jam wajib datang \= catatan ringan tanpa pengurangan poin (T-01). Lebih dari 15 menit \= T-02 (−5). |
| BR-04 | Tidak absen masuk sampai 2 jam setelah jam mulai shift, tanpa izin yang tercatat di jadwal \= mangkir (T-03) **(usulan batas 2 jam)**. |
| BR-05 | Absen di luar radius (default 150 m) tidak ditolak dan tidak langsung mengurangi poin. Admin meninjau, lalu menerima atau menjadikannya temuan manual. |
| BR-06 | Izin keluar pos hanya dapat diajukan jika ada **petugas lain yang bertugas dan berstatus Standby**. Hanya petugas itu yang dapat menyetujui. Selama izin berjalan, petugas penyetuju terkunci berstatus Standby dan tidak dapat mengajukan izin. Saat pergantian shift (08.00 dan 20.00), petugas lama yang masih menunggu di pos dihitung sebagai Standby. |
| BR-07 | Izin yang tidak disetujui dalam 10 menit kedaluwarsa dan memicu notifikasi ke Admin. |
| BR-08 | Pukul 14.00 dan 02.00, Pos 1 berpatroli lebih dulu. Pos 2 berpatroli setelah laporan Pos 1 masuk (atau setelah lewat 30 menit dari jam lapor). |
| BR-09 | Patroli paling lama 30 menit. Semua titik foto wajib harus terisi, termasuk tampak depan setiap unit di area pos pada setiap patroli. Jika ADA TEMUAN, wajib ada foto tambahan dan narasi. **(Usulan)** Patroli di bawah 10 menit ditandai untuk ditinjau Admin, tanpa langsung mengurangi poin. |
| BR-10 | Batas kirim LAPORAN AWAL dan AREA adalah jam lapor \+ 60 menit. LAPORAN AKHIR & SERAH TERIMA dikirim saat pergantian shift. |
| BR-11 | Laporan yang sudah dikirim tidak dapat diubah atau dihapus. Koreksi hanya berupa catatan tambahan. (Ketentuan ini menggantikan aturan "hapus untuk semua orang lalu kirim ulang" di WhatsApp.) |
| BR-12 | Serah terima sah setelah petugas baru menekan DITERIMA. Setelah itu, kondisi yang tidak dicatat menjadi tanggung jawab petugas baru. |
| BR-13 | Petugas lama baru dapat absen pulang setelah serah terima dikonfirmasi dan LAPORAN AWAL petugas baru masuk. |
| BR-14 | (Dijalankan di luar sistem pada v1.0.) Paket hanya diterima di Pos 1\. Paket diserahkan hanya kepada pemiliknya, atau kepada wakil dengan bukti pesan WhatsApp dari pemilik. Satpam tidak menalangi COD dan tidak membuka paket. Paket lebih dari 6 hari dilaporkan ke Admin; lebih dari 14 hari diserahkan ke manajemen. |
| BR-15 | (Dijalankan di luar sistem pada v1.0.) Pintu kamar hanya dibukakan untuk penghuni kamar itu sendiri setelah identitasnya dicocokkan, dan setiap pembukaan wajib dilaporkan. |
| BR-16 | Kendala (HP mati, menangani kejadian, dll.) wajib dilaporkan sebelum batas waktu slot. Laporan tetap wajib dikirim secepatnya. Kendala yang dilaporkan dan disertai bukti menjadi dasar klarifikasi, tetapi tidak otomatis menghapus temuan. |
| BR-17 | Skor bulanan: Aspek A Kehadiran & serah terima (20), B Laporan (30), C Jaga pos & patroli (20), D Paket & buku tamu (15), E Respons instruksi, sikap & penampilan (15). Nilai aspek \= bobot − pengurangan, minimum 0\. Kategori: A 90–100, B 75–89, C 60–74, D \< 60\. |
| BR-18 | Pengecualian hanya oleh Superadmin, dengan alasan wajib, dan tercatat di jejak audit. Klarifikasi diajukan paling lambat 3 hari sejak temuan dibuat. |
| BR-19 | Tangga sanksi: Ringan → teguran lisan, lalu tertulis; ringan ke-3 dalam sebulan dihitung Sedang. Sedang → SP 1\. Berat → SP 2 \+ potong gaji 10% selama 1 bulan. Sangat berat → SP 3 \= PHK. Pelanggaran sedang/berat saat SP berlaku menaikkan SP satu tingkat. Nilai bulanan kategori D → SP naik satu tingkat. Kategori C → teguran tertulis. |
| BR-20 | SP berlaku 6 bulan. Total potongan gaji dalam satu bulan paling banyak 50%. Sistem hanya mencatat; pemotongan gaji dilakukan di luar sistem. |
| BR-21 | Semua foto bukti wajib diambil dari kamera di dalam aplikasi. Mengunggah foto dari galeri tidak tersedia. Waktu yang berlaku adalah waktu server. |
| BR-22 | Satu akun satpam hanya aktif di satu perangkat. Memakai akun orang lain termasuk laporan palsu. |
| BR-23 | Cek kehadiran acak hanya ditujukan kepada petugas yang sedang bertugas sesuai jadwal. Batas respons 10 menit (dapat diatur); jumlah awal maksimal 2 kali per shift (usulan). Jika petugas sedang patroli atau izin keluar pos, cek tetap berlaku dan swafoto dapat diambil di lokasi mana pun di area. Pengaturan HP agar notifikasi tidak ditahan menjadi bagian pelatihan. |

# **8\. Katalog Temuan dan Poin**

Katalog disimpan di database dan dapat diubah oleh Superadmin (FR-48). Nilai awalnya mengikuti SE Peraturan Kerja Satpam. Baris bertanda **(usulan)** belum diatur di SE dan menunggu konfirmasi Product Owner.

| Kode | Temuan | Deteksi | Aspek | Poin | Tingkat |
| ----- | ----- | ----- | :---: | :---: | ----- |
| T-01 | Absen terlambat ≤ 15 menit dari jam wajib datang | Otomatis | A | 0 | Ringan (tercatat) |
| T-02 | Absen terlambat \> 15 menit | Otomatis | A | −5 | Ringan |
| T-03 | Mangkir (tidak absen tanpa izin) | Otomatis | A | −20 | Berat |
| T-04 | Serah terima tidak dikonfirmasi dalam 15 menit (petugas baru) | Otomatis | A | −3 | Ringan |
| T-05 | Laporan terlambat (lewat jam lapor \+ 60 menit) | Otomatis | B | −2 | Ringan |
| T-06 | Laporan / patroli tidak dilakukan | Otomatis | B | −5 | Sedang |
| T-07 | Patroli lebih dari 30 menit (usulan) | Otomatis | C | −2 | Ringan |
| T-08 | Tidak merespons permintaan izin rekan dalam 10 menit (usulan) | Otomatis | C | −3 | Ringan |
| T-09 | Absen di luar area, setelah ditinjau tidak dapat diterima | Manual dari antrean | A | −5 | Ringan |
| T-10 | Tidak berada di pos / pos ditinggal di luar ketentuan | Manual | C | −10 | Berat |
| T-11 | Kedapatan tidur saat bertugas | Manual | C | −20 | Berat |
| T-12 | Tidak memberhentikan/menanyai orang atau kendaraan yang masuk (usulan poin) | Manual | C | −5 | Sedang |
| T-13 | Membiarkan driver/penjemput masuk gedung atau koridor (usulan poin) | Manual | C | −10 | Berat |
| T-14 | Catatan paket atau buku tamu tidak lengkap (per temuan) | Manual | D | −3 | Ringan |
| T-15 | Paket hilang karena tidak dicatat | Manual | D | −15 | Berat |
| T-16 | Instruksi manajemen di WhatsApp tidak dibalas/dijalankan tanpa alasan sah | Manual | E | −5 | Sedang |
| T-17 | Seragam tidak lengkap, sikap tidak sopan, atau keluhan penghuni terbukti | Manual | E | −3 | Ringan |
| T-18 | Laporan palsu (foto/isi tidak sesuai kenyataan, memakai akun orang lain) | Manual | B | −5 | Berat |
| T-20 | Tidak merespons cek kehadiran dalam batas waktu (usulan) | Otomatis | A | −5 | Sedang |
| T-19 | Pelanggaran sangat berat (pencurian, narkoba/miras/judi, kekerasan, pelecehan, bekerja sama dengan pelaku kejahatan) | Manual | – | – | Sangat berat (SP 3 \= PHK) |

| Instruksi khusus tetap dikirim lewat WhatsApp (D-03), sehingga respons instruksi (T-16) tidak dapat dideteksi sistem. Admin mencatatnya sebagai temuan manual dengan tangkapan layar WhatsApp sebagai bukti. |
| :---- |

# **9\. Daftar Use Case**

| ID | Use case | Aktor | Hasil |
| ----- | ----- | ----- | ----- |
| UC-01 | Login dan daftarkan perangkat | Semua | Sesi aktif sesuai peran |
| UC-02 | Absen masuk / pulang | Satpam | Kehadiran tercatat, ditandai jika di luar area |
| UC-03 | Minta dan setujui izin keluar pos | Satpam | Status pos diperbarui; kedua pos tidak kosong |
| UC-04 | Patroli dan kirim laporan AWAL/AREA | Satpam | Laporan dengan foto titik wajib tersimpan |
| UC-05 | Serah terima shift | Satpam | Serah terima dikonfirmasi, tanggung jawab berpindah |
| UC-06 | Terima dan serahkan paket (backlog v1.1) | Satpam | Paket tercatat dengan bukti |
| UC-07 | Catat buka pintu kamar (backlog v1.1) | Satpam | Log pembukaan pintu tersimpan |
| UC-08 | Lapor kendala (lapor kejadian: backlog v1.1) | Satpam | Kendala tercatat sebagai dasar klarifikasi |
| UC-09 | Lihat temuan dan ajukan klarifikasi | Satpam | Klarifikasi masuk antrean |
| UC-10 | Kelola jadwal | Admin | Jadwal dan pos bulan berjalan tersedia |
| UC-11 | Pantau dashboard dan antrean tinjauan | Admin | Masalah ditangani tepat waktu |
| UC-12 | Buat temuan manual dengan bukti | Admin | Poin berkurang sesuai katalog |
| UC-13 | Putuskan klarifikasi dan pengecualian | Superadmin | Poin final dan jejak audit |
| UC-14 | Tutup buku penilaian dan cetak kartu | Superadmin | Skor bulan terkunci |
| UC-15 | Catat SP | Superadmin | SP aktif dan masa berlakunya tercatat |
| UC-16 | Kelola pengguna, perangkat, dan pengaturan | Superadmin | Konfigurasi tersimpan |
| UC-17 | Picu / jadwalkan cek kehadiran acak | Admin | Cek kehadiran terkirim ke petugas yang bertugas |
| UC-18 | Respons cek kehadiran | Satpam | Kehadiran terverifikasi dengan swafoto dan lokasi |
| UC-19 | Cari foto tampak depan unit | Admin | Foto unit berurutan per jam sebagai acuan CCTV |

# **10\. Rancangan Layar**

## **10.1 Beranda Satpam: tombol sesuai keadaan**

Beranda selalu menampilkan: nama, shift dan pos hari ini, status (Standby/Patroli/Di Luar Pos), status rekan di pos lain, dan slot laporan berikutnya beserta hitung mundurnya. Di bawahnya hanya ada **satu sampai dua tombol besar** sesuai keadaan:

| Keadaan | Tombol utama yang tampil |
| ----- | ----- |
| Cek kehadiran aktif (menimpa semua keadaan lain) | CEK KEHADIRAN – AMBIL SWAFOTO (layar penuh, dengan hitung mundur) |
| Belum absen, jam shift mendekat | ABSEN MASUK |
| Petugas lama mengirim serah terima | CEK & TERIMA SERAH TERIMA |
| Waktunya patroli | MINTA IZIN PATROLI |
| Rekan meminta izin | SETUJUI – SAYA STANDBY (dengan bunyi notifikasi) |
| Izin disetujui | MULAI PATROLI |
| Sedang patroli | Checklist titik foto dan unit \+ SELESAI & KIRIM LAPORAN |
| Sedang di luar pos (bukan patroli) | KEMBALI KE POS |
| Pengganti sudah datang | KIRIM LAPORAN AKHIR & SERAH TERIMA |
| Pengganti sudah kirim LAPORAN AWAL | ABSEN PULANG |

Tombol kecil yang selalu tersedia: **Kendala**, **Izin Keluar Pos**, **Temuan Saya**, **Jadwal Saya**.

## **10.2 Daftar Layar**

| No | Layar | Akses | Elemen utama |
| ----- | ----- | ----- | ----- |
| 1 | Login / PIN | Semua | Username, PIN 6 digit (dan password untuk admin) |
| 2 | Beranda Satpam | Satpam | Lihat 10.1 |
| 3 | Kamera | Satpam | Kamera di dalam aplikasi, nama titik foto/kode unit, tanda air otomatis |
| 4 | Patroli | Satpam | Timer, checklist titik dan unit sesuai rute, AMAN/ADA TEMUAN, narasi, kirim |
| 5 | Serah Terima | Satpam | Ringkasan otomatis, isian singkat, tombol DITERIMA / DITERIMA DENGAN CATATAN |
| 6 | Cek Kehadiran | Satpam | Layar penuh, hitung mundur, swafoto \+ lokasi |
| 7 | Kendala | Satpam | Form singkat (Buka Pintu dan Kejadian: backlog v1.1) |
| 8 | Temuan Saya | Satpam | Daftar temuan, poin bulan ini, ajukan klarifikasi |
| 9 | Dashboard Langsung | Admin | Status 2 pos, slot hari ini, cek kehadiran berjalan, alert, tombol picu cek kehadiran |
| 10 | Antrean Tinjauan | Admin | Absen di luar area, klarifikasi, usulan pengecualian, patroli \< 10 menit |
| 11 | Temuan | Admin | Daftar, filter, tambah temuan manual \+ bukti, keputusan (Superadmin) |
| 12 | Penilaian Bulanan | Admin | Tabel skor A–E, kategori, peringkat, tutup buku, cetak kartu |
| 13 | SP | Superadmin | Rekomendasi, pencatatan, masa berlaku |
| 14 | Jadwal | Admin | Grid bulanan L/P/M/OFF, impor Excel, ubah per tanggal |
| 15 | Riwayat & Foto Unit | Admin | Absen, cek kehadiran, patroli \+ galeri foto, laporan, serah terima; pencarian foto per unit dan tanggal (FR-51) |
| 16 | Pengguna & Pengaturan | Superadmin | Akun, reset PIN/perangkat, radius, titik foto, jam lapor, batas waktu, katalog temuan, unit/kamar |

# **11\. Entitas Data dan Kebutuhan Non-Fungsional**

## **11.1 Entitas Data Utama**

Skema rinci diserahkan ke developer. Entitas minimum yang harus ada:

| Entitas | Isi pokok |
| ----- | ----- |
| proyek, pos, titik\_foto, unit | Lokasi multi-proyek, 2 pos per proyek, titik foto wajib per pos, daftar unit beserta urutan rute patroli |
| pengguna, perangkat | Akun, peran, PIN (hash), perangkat terdaftar |
| jadwal | Kode shift per pengguna per tanggal, perubahan beserta alasan |
| absensi | Masuk/pulang, foto, koordinat, jarak, status tinjauan |
| izin\_keluar\_pos | Jenis, peminta, penyetuju, waktu minta/setuju/kembali, status |
| patroli, foto\_patroli | Slot, waktu mulai/selesai, durasi, kondisi, narasi, foto per titik dan per unit (dengan kode unit), foto tambahan |
| cek\_kehadiran | Pemicu (manual/acak), target, waktu kirim, waktu respons, foto, lokasi, status |
| slot\_laporan, laporan, catatan\_tambahan | Kewajiban per jam lapor, isi laporan, status tepat waktu |
| serah\_terima | Petugas lama/baru, isi, konfirmasi, catatan |
| paket (backlog v1.1) | Nomor urut, unit/kamar, foto, kondisi, penerimaan, penyerahan, bukti, umur |
| kendala; buka\_pintu dan kejadian (backlog v1.1) | Log dan laporan operasional |
| katalog\_temuan, temuan, klarifikasi, keputusan | Jenis, poin, aspek, tingkat; temuan per satpam; klarifikasi; keputusan pengecualian |
| penilaian\_bulanan, sp | Skor per aspek, kategori, status tutup buku; SP beserta masa berlaku dan berkas |
| audit\_log, notifikasi, pengaturan | Jejak perubahan, antrean notifikasi, konfigurasi |

## **11.2 Kebutuhan Non-Fungsional**

| ID | Parameter | Target |
| ----- | ----- | ----- |
| NFR-01 | Perangkat | Berjalan di HP Android kelas bawah (RAM 2 GB, Android 9 ke atas, Chrome terbaru), dapat dipasang ke layar utama (PWA). Kamera dan GPS diakses lewat browser. |
| NFR-02 | Kecepatan | Beranda satpam terbuka ≤ 3 detik pada jaringan 3G. Foto dikompres di HP menjadi ≤ 300 KB sebelum dikirim. |
| NFR-03 | Ketersediaan | Sistem dipakai 24 jam. Target ketersediaan ≥ 99% per bulan. |
| NFR-04 | Waktu | Zona waktu Asia/Jakarta. Semua cap waktu memakai waktu server. |
| NFR-05 | Keamanan | HTTPS wajib; PIN dan password disimpan sebagai hash; hak akses ditegakkan di server; batas percobaan login (5 kali salah \= kunci 15 menit); jejak audit tidak dapat dihapus. |
| NFR-06 | Penyimpanan | Perkiraan ±100–110 foto patroli per hari (8 patroli × 13 foto) ditambah swafoto absen dan cek kehadiran. Foto tampak depan unit disimpan minimal 90 hari; foto lain minimal 12 bulan. Backup harian dengan salinan di luar server. |
| NFR-07 | Kegunaan | Satpam dapat menyelesaikan satu patroli tanpa mengetik jika kondisinya AMAN. Pelatihan satpam ≤ 1 jam. Semua teks berbahasa Indonesia sederhana. |
| NFR-08 | Privasi | Data penghuni (nama, kamar) hanya terlihat oleh pengguna yang login. Foto dan lokasi satpam hanya dipakai untuk keperluan kerja. |

# **12\. Kasus Uji Acuan**

| ID | Skenario | Hasil yang diharapkan |
| ----- | ----- | ----- |
| TC-01 | Pos 1 sedang patroli, lalu Pos 2 meminta izin keluar pos | Tombol izin nonaktif: "Tunggu rekan kembali ke pos" |
| TC-02 | Pos 1 meminta izin dan Pos 2 tidak merespons 10 menit | Izin kedaluwarsa, Admin menerima notifikasi, T-08 dibuat untuk Pos 2 (jika usulan disetujui) |
| TC-03 | Pukul 14.10 Pos 2 mencoba meminta izin patroli sebelum laporan Pos 1 masuk | Ditolak dengan pesan "Tunggu laporan Pos 1"; terbuka otomatis pukul 14.30 |
| TC-04 | Satpam mencoba menyelesaikan patroli Pos 1 dengan 9 dari 10 foto unit | Tombol Selesai nonaktif; unit yang belum difoto ditandai |
| TC-05 | Satpam mencoba memilih foto dari galeri | Tidak ada pilihan galeri; hanya kamera di dalam aplikasi |
| TC-06 | Pilih ADA TEMUAN tanpa narasi | Pengiriman ditolak; narasi wajib minimal 20 karakter |
| TC-07 | Laporan AREA slot 14.00 dikirim pukul 15.05 | Status Terlambat; temuan T-05 (−2) dibuat otomatis |
| TC-08 | Slot 02.00 tidak dikirim sampai pukul 03.00 | Status Tidak dikirim; temuan T-06 (−5) |
| TC-09 | Petugas lama menekan Absen Pulang sebelum LAPORAN AWAL pengganti masuk | Tombol nonaktif dengan alasan yang jelas |
| TC-10 | Serah terima tidak dikonfirmasi 15 menit | Pengingat terkirim; temuan T-04 untuk petugas baru |
| TC-11 | Absen masuk 400 m dari titik pusat | Absen tercatat dengan tanda "di luar area" dan masuk antrean tinjauan; poin tidak langsung berkurang |
| TC-12 | Admin mengusulkan pembatalan temuan | Poin belum berubah sampai Superadmin memutuskan; keputusan dan alasan tercatat di audit |
| TC-13 | Superadmin membatalkan temuan T-05 dengan alasan | Poin aspek B kembali; jejak audit berisi nilai sebelum dan sesudah |
| TC-14 | Akun satpam login dari HP kedua | Ditolak sampai Superadmin mereset perangkat |
| TC-15 | Total pengurangan aspek B melebihi 30 | Nilai aspek B \= 0, tidak negatif |
| TC-16 | Admin mencari foto unit B12A pada tanggal tertentu | Semua foto tampak depan B12A hari itu tampil berurutan dengan jamnya |
| TC-17 | Penilaian bulan sudah ditutup, lalu temuan baru ingin ditambahkan ke bulan itu | Ditolak; temuan hanya bisa dibuat untuk bulan berjalan |
| TC-18 | Cek kehadiran pukul 03.10, tidak direspons sampai 03.20 | Temuan T-20 dibuat; Admin menerima notifikasi |
| TC-19 | Satpam membuka aplikasi saat cek kehadiran aktif | Layar penuh cek kehadiran tampil sebelum layar lain |
| TC-20 | Satpam merespons cek kehadiran saat sedang patroli | Respons diterima; patroli tetap berjalan |

## **12.1 Kriteria Lulus UAT**

* 100% skenario Must lulus.

* Kelima satpam dapat menyelesaikan satu shift penuh di aplikasi setelah pelatihan ≤ 1 jam.

* Skor bulanan dari sistem sama dengan hitungan manual pada data uji 1 minggu.

* Tidak ada bug Critical atau Blocker yang masih terbuka.

# **13\. Rencana Rilis**

| Target Product Owner: minggu ini. Cakupan penuh tidak realistis diselesaikan dalam satu minggu tanpa mengorbankan pengujian. Karena itu rilis dibagi menjadi tahap. Tahap 1 berfokus pada patroli dan kehadiran, yaitu celah kepatuhan terbesar dari evaluasi minggu pertama, dan sudah bisa menggantikan laporan WhatsApp. Developer diminta memberi estimasi per tahap. |
| :---- |

| Tahap | Cakupan | Hasil |
| ----- | ----- | ----- |
| 1 (prioritas) | Akun dan perangkat (FR-01–04), jadwal (FR-05–06), absensi (FR-08–11), izin keluar pos dan patroli termasuk foto unit (FR-12–18), laporan dan serah terima (FR-21–28), cek kehadiran acak (FR-52–54), dashboard langsung (FR-43), pencarian foto unit (FR-51), notifikasi (FR-47), pengaturan dasar (FR-48) | Patroli, laporan, serah terima, dan kehadiran berpindah dari WhatsApp ke aplikasi |
| 2 | Temuan otomatis dan manual, klarifikasi, pengecualian, audit (FR-34–38), penilaian bulanan (FR-39–41), antrean tinjauan (FR-44), riwayat (FR-45) | Penilaian kinerja otomatis |
| 3 | SP (FR-42), rekap Excel (FR-46), mode sinyal lemah (FR-49), pengingat (FR-19–20), validasi jadwal (FR-07), statistik cek kehadiran (FR-55) | Penyempurnaan |
| Backlog v1.1 | Paket (FR-29–31), buka pintu kamar (FR-32), laporan kejadian (FR-33) | Modul operasional di luar patroli |

Selama Tahap 2 belum selesai, data dari Tahap 1 tetap tersimpan. Temuan untuk periode itu dapat dihitung ulang setelah mesin temuan aktif, sehingga tidak ada data penilaian yang hilang.

# **14\. Risiko dan Mitigasi**

| ID | Risiko | Mitigasi |
| ----- | ----- | ----- |
| RSK-01 | Satpam menolak atau kesulitan memakai aplikasi | Satu halaman utama, tombol kontekstual, pelatihan langsung, masa adaptasi 1 minggu tanpa temuan yang mengurangi poin |
| RSK-02 | HP pribadi rusak, kuota habis, atau baterai lemah | Tombol Lapor Kendala, mode sinyal lemah, reset perangkat cepat oleh Superadmin. Pertimbangkan subsidi kuota. |
| RSK-03 | GPS HP murah meleset sehingga absen sah tertandai di luar area | Absen tidak ditolak, hanya ditandai lalu ditinjau (BR-05) |
| RSK-04 | Foto layar dari HP lain dipakai sebagai bukti | Tanda air dan waktu server, galeri foto per patroli di dashboard, temuan manual T-18 |
| RSK-05 | Notifikasi push tidak muncul (pengaturan baterai Android) | Panduan pengaturan HP saat pelatihan; status persetujuan juga tampil saat aplikasi dibuka |
| RSK-06 | Pengecualian dianggap pilih kasih | Hanya Superadmin yang dapat memutuskan, alasan wajib, jejak audit permanen |
| RSK-07 | Dua sistem berjalan bersamaan (WhatsApp dan aplikasi) sehingga satpam mengisi dua kali | Setelah Tahap 1 live, laporan dan serah terima hanya di aplikasi. WhatsApp khusus untuk instruksi dan darurat. |
| RSK-09 | Notifikasi cek kehadiran tertahan oleh pengaturan hemat baterai, sehingga satpam terkena temuan bukan karena lalai | Batas respons 10 menit, layar penuh setiap kali aplikasi dibuka, pengaturan HP saat pelatihan, klarifikasi dengan bukti |
| RSK-10 | 13 foto per patroli membuat patroli lebih lama dan foto unit asal-asalan | Batas 30 menit tetap; urutan unit mengikuti rute; galeri foto per patroli ditinjau Admin; temuan manual T-18 untuk foto yang tidak sesuai |
| RSK-08 | Tenggat terlalu pendek sehingga pengujian dikorbankan | Rilis bertahap (Bab 13). Tahap 1 hanya live setelah UAT minimal 1 hari bersama satpam. |

# **15\. Keputusan Desain dan Hal yang Perlu Dikonfirmasi**

| ID | Keputusan | Alasan / catatan |
| ----- | ----- | ----- |
| D-01 | Urban Guard adalah sistem terpisah, khusus kinerja satpam, termasuk penilaiannya. | Keputusan Product Owner. Tidak digabung dengan UrbanStyle atau buku tamu SSV. |
| D-02 | Data multi-proyek; v1.0 hanya aktif di Casa Nawasena. | Menambah dukungan multi-proyek belakangan jauh lebih mahal. |
| D-03 | Instruksi khusus dari backoffice/manajemen dan komunikasi darurat tetap lewat WhatsApp grup "Urban Guard". | Keputusan Product Owner. Respons instruksi dinilai lewat temuan manual T-16. |
| D-04 | Tanpa titik QR/NFC pada v1.0. Bukti patroli memakai foto titik wajib dari kamera. | QR dinilai masih sulit diterapkan. |
| D-05 | Satpam memakai HP pribadi, dan satu akun terikat ke satu perangkat. | Mencegah titip absen/laporan. |
| D-06 | Absen di luar radius ditandai dan ditinjau, tidak ditolak. | Akurasi GPS HP murah rendah. |
| D-07 | Foto hanya dari kamera di dalam aplikasi, tanpa pilihan galeri. | Mencegah foto usang. |
| D-08 | Laporan final dan hanya dapat diberi catatan tambahan. | Menggantikan aturan WhatsApp "hapus untuk semua orang lalu kirim ulang". Lebih kuat sebagai bukti. |
| D-09 | Teknologi diserahkan ke developer, dengan syarat: aplikasi web yang dapat dipasang di HP (PWA), kamera dan GPS lewat browser, notifikasi push. | Keputusan Product Owner. |
| D-10 | Buku tamu dan driver online tidak dicatat di sistem pada v1.0. | Sesuai SOP: driver tidak dicatat; buku tamu tetap manual. Jumlah tamu cukup diisi angka di serah terima. |
| D-11 | Sistem memberi rekomendasi sanksi, tetapi keputusan SP tetap di tangan manusia. | SP memerlukan klarifikasi dan tanda tangan. |
| D-12 | v1.0 berfokus pada patroli dan kehadiran; paket, buka pintu kamar, dan laporan kejadian menjadi backlog v1.1. | Keputusan Product Owner. Serah terima tetap ada karena mengunci absen pulang dan menjaga pos tidak kosong saat ganti shift. |
| D-13 | Foto perimeter dalam digantikan oleh foto tampak depan setiap unit. | Keputusan Product Owner: merekam kondisi terakhir unit dan mempersempit pencarian CCTV. |
| D-14 | Cek kehadiran acak dengan respons swafoto dalam 10 menit. | Keputusan Product Owner: mendeteksi petugas yang tidak berada di pos atau tertidur. |

## **15.1 Perlu Konfirmasi Product Owner**

Developer memakai nilai awal di bawah ini sampai ada keputusan. Semuanya dapat diubah di Pengaturan tanpa mengubah kode.

| No | Hal | Nilai awal |
| ----- | ----- | ----- |
| 1 | Poin untuk patroli \> 30 menit (T-07) | −2, ringan |
| 2 | Poin untuk tidak merespons izin rekan (T-08) | −3, ringan |
| 3 | Poin T-12 dan T-13 (driver/orang masuk); tingkatnya sudah ada di SE, poinnya belum | −5 sedang dan −10 berat |
| 4 | Batas mangkir (BR-04) | 2 jam setelah jam mulai shift |
| 5 | Patroli di bawah 10 menit ditandai untuk ditinjau (BR-09) | Aktif, tanpa pengurangan poin |
| 6 | Radius absen dan titik pusat area | 150 m dari Pos 1 |
| 7 | Daftar dan kode unit, termasuk "B1" di area Pos 1\. **Wajib dikonfirmasi sebelum Tahap 1 dibangun**, karena setiap unit menjadi titik foto wajib. | Menunggu konfirmasi daftar unit |
| 8 | Masa adaptasi aplikasi: temuan tercatat tanpa mengurangi poin | 7 hari setelah Tahap 1 live |
| 9 | Poin T-20 (tidak merespons cek kehadiran) dan jumlah cek kehadiran per shift | −5 sedang; maksimal 2 kali per shift |

## **15.2 Dampak ke Dokumen SOP**

Saat Tahap 1 live, dokumen berikut harus diperbarui agar tetap sinkron dengan aplikasi:

* **SE Lampiran I Bagian 2, 3.3, 6 dan Lampiran III:** laporan, izin patroli, dan serah terima pindah ke aplikasi; aturan "hapus lalu kirim ulang" diganti "laporan final \+ catatan tambahan".

* **SE Lampiran I Bagian 1:** fungsi Grup WhatsApp "Urban Guard" menjadi instruksi dan darurat saja.

* **SE Lampiran II (Kartu Tugas), Buku Panduan Bagian 2, 3, 9 dan Infografis:** langkah WhatsApp diganti langkah aplikasi.

* **Foto tampak depan setiap unit:** SE Bagian 3.3 dan Lampiran III, Kartu Tugas kotak 2, Buku Panduan Bagian 3, dan infografis (aturan titik foto wajib).

* **Cek kehadiran acak:** SE Lampiran I Bagian 2 atau 6 dan Bagian 11, serta Buku Panduan Bagian 2 dan 10, supaya temuan T-20 punya dasar tertulis.

* **Lembar Pernyataan (Lampiran VI):** tambahkan persetujuan bahwa data aplikasi (foto, lokasi, waktu, respons cek kehadiran) dipakai sebagai bukti penilaian.

* Buku Paket kertas tetap dipakai pada v1.0 (modul paket masuk backlog v1.1).

# **16\. Lembar Pengesahan**

PRD ini menjadi acuan pengembangan setelah ditinjau dan disetujui pihak berikut.

| Peran | Nama | Tanggal | Persetujuan |
| ----- | ----- | ----- | ----- |
| Product Owner | M. Aditia Firdaus |  | \[ \] Disetujui   \[ \] Revisi |
| Lead Developer |  |  | \[ \] Disetujui   \[ \] Revisi |
| Kepala Pengelolaan |  |  | \[ \] Disetujui   \[ \] Revisi |
| Project Sponsor | Direktur Utama PT Rancang Bangun Sedaya |  | \[ \] Disetujui   \[ \] Revisi |

