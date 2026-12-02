# Test Case Uji Fungsional & Demo — Urban Guard (Tahap 1–3 + Penilaian Kinerja)

Dokumen ini untuk menguji alur aplikasi langsung dengan jam sungguhan, sekaligus menjadi naskah demo ke tim. Kerjakan berurutan; tiap baris punya kolom **Hasil** untuk dicentang (✓ sesuai / ✗ tidak sesuai + catatan).

---

## 0. Persiapan

### 0.1 Alamat & perangkat
| Kebutuhan | Keterangan |
|---|---|
| Alamat | Laptop: `http://localhost:8080`. **HP: pakai alamat ngrok (https)** — kamera & GPS hanya jalan di https. |
| Perangkat | Minimal **1 laptop (Superadmin) + 1–2 HP (satpam)**. Satu browser hanya bisa login satu akun; untuk akun kedua di perangkat yang sama pakai jendela **Incognito** atau browser lain. |
| Izin HP | Izinkan **Kamera, Lokasi, Notifikasi** saat diminta. |
| Kunci 1-HP | Sedang **dimatikan** (masa uji) — satu akun boleh dicoba di HP mana saja. |

### 0.2 Akun
| Peran | Username | Password |
|---|---|---|
| Superadmin | `superadmin`, `admin1` | *diberikan terpisah (tidak ditulis di repo)* |
| Satpam | `erwin`, `robby`, `juan`, `ilham`, `yudi` | *diberikan terpisah oleh Superadmin* |

### 0.3 Jadwal uji (26–30 Nov) — Desember tetap persis PDF
| Tanggal | L · Pos 2 (08.00–08.00) | P · Pos 1 (08.00–20.00) | M · Pos 1 (20.00–08.00) |
|---|---|---|---|
| Kam 26 Nov | – | – | **Robby** |
| Jum 27 Nov | **Juan** | **Ilham** | **Robby** |
| Sab 28 Nov | Yudi | Erwin | Robby |
| Min 29 Nov | Ilham | Erwin | Juan |
| Sen 30 Nov | Robby | Erwin | Yudi |
| Sel 1 Des → | *sesuai PDF* (Juan L, Ilham P, Erwin M) | | |

**Jam penting:** tombol Absen Masuk muncul **60 menit sebelum** shift · patroli pukul **jam mulai shift, 14.00, 02.00** (Long juga 20.00) · Laporan Akhir dibuka **60 menit sebelum** shift selesai · tak absen **2 jam** setelah jam mulai = **MANGKIR** otomatis.

---

## A. Akun & akses (Superadmin) — bisa dites kapan saja

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| A-01 | Buka alamat aplikasi, login `superadmin`. | Langsung masuk panel **/admin** (Dashboard). | |
| A-02 | Keluar, login `robby`. | Masuk **aplikasi satpam** (tombol besar), bukan panel. | |
| A-03 | Login `yudi` dengan password salah **5×**. | Ke-5: "akun terkunci 15 menit". Password benar pun ditolak. | |
| A-04 | Superadmin → **Pengguna** → `yudi` → **Kelola** → **Buka kunci login**. Login `yudi` lagi. | Berhasil login. | |
| A-05 | Pengguna → **Tambah pengguna** (mis. "Pak Uji", `uji1`). Lalu **Ubah data**, lalu **Hapus akun**. | Muncul di daftar → nama berubah → hilang dari daftar. | |
| A-06 | Buka form tambah pengguna, lihat pilihan **Peran**. | Hanya **Satpam** dan **Superadmin**. | |
| A-07 | Saat login sebagai satpam, buka `/admin` di alamat bar. | Dikembalikan ke aplikasi satpam (tidak bisa masuk panel). | |

## B. Jadwal & pengaturan (Superadmin)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| B-01 | Menu **Jadwal** → pilih bulan **Desember 2026**. Cocokkan 5 sel acak dengan PDF (mis. 1 Des Erwin **M**, 8 Des Erwin **L**, 14 Des Yudi **M**, 26 Des Ilham **M**, 31 Des Juan **L**). | Semua sama dengan PDF. Tidak ada kotak kuning peringatan. | |
| B-02 | Pilih **November 2026**. | Jadwal uji 26–30 Nov sesuai tabel 0.3. | |
| B-03 | Klik satu sel Desember → ganti kode **tanpa alasan** → Simpan. | Ditolak: wajib alasan. Isi alasan → tersimpan. **Kembalikan** ke nilai PDF. | |
| B-04 | Klik sel tanggal yang sudah lewat. | Tidak bisa diubah. | |
| B-05 | **Template Excel** → unduh. | Berkas .xlsx berisi nama satpam & tanggal. | |
| B-06 | **Pengaturan → Area absen**: periksa titik pusat **−6.5674757, 106.7299187** (pin Google Maps Casa Nawasena), radius 150 m. Absen dari Pos 1 & Pos 2. Bila masih "di luar area", berdiri di Pos 1 → **Pakai lokasi saya** → Simpan. | Absen di pos tidak ditandai "di luar area". | |

## C. Satpam — satu shift penuh (malam ini: **Robby**, shift M 26 Nov)

| ID | Waktu | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| C-01 | sebelum 19.00 | Login `robby` di HP. | Semua tombol shift M tampil tetapi terkunci (Absen masuk pukul 19:00, Patroli 20:00 & 02:00, Laporan akhir 07:00, Absen pulang 08:00) + hitung mundur. | |
| C-02 | ≥ 19.00 | Kartu **Siapkan HP Anda** → Izinkan Kamera, Lokasi, Notifikasi. | Tiga titik berubah hijau. | |
| C-03 | ≥ 19.00 | Tekan **ABSEN MASUK** → swafoto → **Pakai foto**. | "Absen masuk tercatat". Status **JAGA POS**. Muncul daftar **Tugas shift ini** (Absen masuk ✓, Patroli 20:00, Patroli 02:00, Laporan akhir, Absen pulang). | |
| C-04 | ≥ 19.00 | Laptop Superadmin → **Dashboard**. | Kartu Pos 1 berisi **Pak Robby**, jam masuk. Pos 2 **KOSONG** (memang tak ada shift L hari ini). | |
| C-05 | 19.00–19.59 | Lihat Beranda Robby. | Kartu **Tugas shift ini**: Absen masuk ✓; **MULAI PATROLI**, **KIRIM LAPORAN AKHIR**, **ABSEN PULANG** tampil abu-abu bergembok (tidak bisa ditekan) dengan jam bukanya; **Jaga pos** + hitung mundur ke 20:00. | |
| C-06 | ≥ 20.00 | Tekan **MULAI PATROLI** (langsung, **tanpa izin rekan**). | Layar patroli: "0 dari 13 titik", timer 30 menit. Dashboard: status **PATROLI**. | |
| C-07 | patroli | Ambil 2–3 foto, lalu lihat tombol **Selesai & kirim laporan**. | Tombol terkunci + tulisan "Masih ada X titik…". | |
| C-08 | patroli | Ambil semua 13 foto (Lanjut otomatis menyala → kamera terbuka lagi sendiri). Ketuk nomor titik yang sudah ✓. | Bisa mengulang foto titik itu. | |
| C-09 | patroli | Pilih **ADA TEMUAN**, tulis < 20 huruf. | Tombol kirim terkunci: "Narasi minimal 20 karakter", lalu "Tambahkan minimal 1 foto temuan". | |
| C-10 | patroli | Pilih **AMAN**, isi paket (tombol + / −), **Selesai & kirim laporan**. | "Patroli selesai, laporan terkirim". Status kembali **JAGA POS**; checklist "Patroli 20:00" tercoret. | |
| C-11 | sesudah | Superadmin → **Riwayat** → Patroli → klik baris. | Tampil 13 foto berurutan + kondisi. | |
| C-12 | sesudah | Superadmin → **Foto per Unit** → pilih unit A1, tanggal hari ini. | Foto tampak depan A1 dari patroli tadi. | |
| C-13 | kapan saja | Superadmin → Dashboard → **Picu cek kehadiran sekarang**. | HP Robby: **layar merah CEK KEHADIRAN** + hitung mundur 10 menit (bunyi & getar). Menu lain tidak bisa dipakai. | |
| C-14 | | Robby tekan **AMBIL SWAFOTO** → Pakai foto. | "Kehadiran terverifikasi"; layar merah hilang. Superadmin → **Cek Kehadiran**: status Direspons + lama respons. | |
| C-15 | | Picu cek lagi, **jangan dijawab** 10 menit. | Status **Terlewat**; Superadmin dapat notifikasi. | |
| C-16 | | Robby → **Kendala** → tulis "uji kendala sinyal" → Kirim. | "Kendala terkirim ke Superadmin". Tampil di Riwayat → Kendala. | |

## D. Pergantian shift pagi — Jum 27 Nov 07.00–08.30 *(inti alur sederhana)*

Pelaku: **Robby** (M, pulang) · **Ilham** (P, Pos 1) · **Juan** (L, Pos 2). Siapkan 3 HP/jendela.

| ID | Waktu | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| D-01 | ≥ 07.00 | Ilham & Juan **ABSEN MASUK**. | Keduanya JAGA POS; Dashboard: Pos 1 = Robby + Ilham, Pos 2 = Juan. | |
| D-02 | ≥ 07.00 | Robby: tombol **KIRIM LAPORAN AKHIR** muncul. Isi paket masuk/diambil/sisa/pintu kamar, **foto rak paket**, jumlah tamu, pesan → Kirim. | "Laporan akhir terkirim. Sekarang tekan ABSEN PULANG." | |
| D-03 | langsung | Robby: **ABSEN PULANG** → swafoto. | Berhasil **tanpa menunggu** Ilham menekan DITERIMA (pengganti sudah datang). | |
| D-04 | | Ilham: tombol **CEK & TERIMA SERAH TERIMA** → baca ringkasan + foto rak → **DITERIMA**. | "Serah terima diterima. Selamat bertugas!" | |
| D-05 | ≥ 08.00 | Ilham & Juan tekan **MULAI PATROLI** bersamaan. | **Keduanya bisa** (tidak saling menunggu, tidak ada urutan Pos 1/Pos 2). Juan (Pos 2) checklist 13 titik Pos 2. | |
| D-06 | | Ulangi D-04 tapi **sebelum** menekan DITERIMA, coba MULAI PATROLI dulu *(bila D-04 belum dilakukan)*. | Patroli tetap bisa; serah terima tidak mengunci. | |
| D-07 | | Coba tombol **Kembali** (Android) saat di layar patroli / jadwal / lembar pengaturan. | Kembali ke Beranda / menutup lembar — **tidak keluar aplikasi**. Di Beranda, Kembali = keluar. | |

## E. Patroli siang & aturan pulang — Jum 27 Nov

| ID | Waktu | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|---|
| E-01 | ≥ 14.00 | Ilham & Juan **MULAI PATROLI** pukul 14.00. | Keduanya langsung bisa. | |
| E-02 | 15.05 | Kirim patroli 14.00 setelah 15.00. | Tercatat **Terlambat** (Dashboard → Slot laporan). | |
| E-03 | ≥ 19.00 | Ilham **KIRIM LAPORAN AKHIR** sebelum Robby (M) absen. | Terkirim. Tombol **ABSEN PULANG** tampil tapi **mati**: "Absen pulang dibuka pukul 20:00 (atau lebih awal bila pengganti sudah datang)". | |
| E-04 | | Robby **ABSEN MASUK** (shift M 27 Nov). | Tombol pulang Ilham langsung **aktif** → Ilham pulang. | |
| E-05 | | Patroli dikerjakan < 10 menit (foto cepat-cepat). | Masuk **Antrean Tinjauan** "Patroli di bawah 10 menit". | |

## F. Pengecualian & pengawasan (Superadmin)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| F-01 | Satpam absen dari lokasi > radius (atau sebelum B-06). | Absen **tetap tercatat**, ditandai "di luar area", masuk **Antrean Tinjauan** → coba **Terima** dan **Jadikan temuan** (wajib catatan). | |
| F-02 | Petugas terjadwal **tidak absen** sampai +30 menit. | Superadmin dapat notifikasi "belum absen masuk". +2 jam → jadwal **MANGKIR**. | |
| F-03 | Satpam belum kirim Laporan Akhir, jam shift sudah selesai → tekan **ABSEN PULANG**. Lalu: satpam lain sengaja **tidak** absen pulang. | Tombol pulang sudah terbuka otomatis (ada pengingat laporan akhir; tetap bisa pulang). Yang lupa absen pulang: shift ditutup otomatis 2 jam setelah selesai, tercatat "tidak absen pulang", satpam dapat notifikasi. **Tidak ada langkah Superadmin.** | |
| F-04 | **Rute & Unit**: geser satu titik, nonaktifkan, aktifkan lagi. | Berlaku di patroli **berikutnya**; patroli yang sedang jalan tidak berubah. | |
| F-05 | **Katalog Temuan**: ubah poin T-07, centang "Sudah dikonfirmasi PO". | Tanda USULAN hilang. *(Poin baru dipakai di Tahap 2.)* | |
| F-06 | **Pengaturan**: ubah `laporan.akhir_buka_menit_sebelum` jadi 30. | Tombol Laporan Akhir baru muncul 30 menit sebelum shift selesai. **Kembalikan ke 60.** | |

## G. Rasa aplikasi (native) & responsif

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| G-01 | Chrome Android → ⋮ → **Tambahkan ke layar utama / Instal aplikasi**. Buka dari ikon. | Layar penuh tanpa bilah alamat, ikon Urban Guard, warna bilah status mengikuti tema. | |
| G-02 | Di Beranda (posisi paling atas) **tarik layar ke bawah**. | Ikon putar muncul, data disegarkan (juga di panel Superadmin di HP). | |
| G-03 | Pindah menu bawah (Beranda/Kendala/Jadwal/Notifikasi). | Animasi halus, menu aktif bertanda pil; getar halus saat tombol besar ditekan (bila Suara & getar aktif). | |
| G-04 | Buka lembar Pengaturan / form di panel HP. | Lembar naik dari bawah dengan pegangan; Kembali/geser menutupnya. | |
| G-05 | Putar HP mendatar; coba di tablet & laptop. | Tata letak menyesuaikan, tidak ada geser ke samping. | |
| G-06 | Pukul ≥ 18.00 (tampilan Otomatis). | Tema gelap otomatis. | |
| G-07 | Matikan data/wifi sebentar. | Banner "Tidak ada sinyal". Nyalakan → hilang & data segar. | |
| G-08 | **Sinyal lemah saat patroli (FR-49):** mulai patroli dengan sinyal, foto beberapa titik, lalu **mode pesawat** → foto sisa titik → Selesai & kirim. | Foto tetap tersimpan (kotak nomor bergaris putus-putus), muncul "Tanpa sinyal: … disimpan di HP". Beranda: "N data tersimpan di HP". | |
| G-09 | Matikan mode pesawat (atau tekan **Kirim sekarang**). | Banner hilang, "Semua data tertunda sudah terkirim". Superadmin → Riwayat → Laporan/Patroli: pil **tertunda N mnt**; status tepat waktu dihitung dari jam saat diisi. | |
| G-10 | Mode pesawat → **Kendala** → kirim → nyalakan lagi. | Kendala tersimpan lalu terkirim; Superadmin dapat notifikasi berisi "tertunda …". | |
| G-11 | Mode pesawat → coba **Absen masuk** / jawab cek kehadiran. | Ditolak dengan pesan sinyal: absen & cek kehadiran tetap butuh sinyal. | |

## P. Penilaian kinerja (PRD §13)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| P-01 | Satpam: lihat kartu **Nilai saya** di Beranda → tekan. | Periode **26 Nov – 25 Des 2026**, nilai **100 / 100**, kategori **A – Sangat Baik**, 5 aspek (A 20 · B 30 · C 20 · D 15 · E 15). | |
| P-02 | Superadmin: **Dashboard** → kartu **Nilai satpam**; menu **Penilaian Kinerja**. | Semua satpam tampil dengan nilai, kategori, skor aspek, jumlah temuan, tindak lanjut. | |
| P-03 | Satpam absen masuk **> 15 menit** setelah jam wajib datang (mis. M: lewat 19.50+15 = 20.05). | Otomatis temuan **T-02 −5** (aspek A); satpam dapat notifikasi; nilai jadi 95. Terlambat ≤ 15 menit = **T-01 0 poin** (dicatat). | |
| P-04 | Kirim patroli lewat jam lapor + 60 menit (mis. patroli 20.00 dikirim 21.05). | **T-05 −2** (aspek B). | |
| P-05 | Biarkan satu patroli tidak dikerjakan sampai jam lapor + 3 jam. | **T-06 −5** per laporan (aspek B). | |
| P-06 | Patroli lebih dari 30 menit. | **T-07 −2** (aspek C). | |
| P-07 | Picu cek kehadiran, jangan dijawab 10 menit. | **T-20 −5** (aspek A). | |
| P-08 | Pengganti tidak menekan DITERIMA > 15 menit setelah ia absen masuk. | **T-04 −3** untuk petugas baru. | |
| P-09 | Petugas terjadwal tidak absen sampai 2 jam. | Jadwal MANGKIR + **T-03 −20**. | |
| P-10 | Antrean Tinjauan → absen/cek di luar area → **Jadikan temuan** (tanpa alasan, lalu dengan alasan). | Tanpa alasan ditolak. Dengan alasan: **T-09 −5** tercatat. | |
| P-11 | Penilaian Kinerja → **Catat temuan**: tanpa sumber bukti → simpan. Lalu lengkap (mis. T-17, sumber "Aduan penghuni", uraian, lampiran tangkapan layar PNG). | Tanpa sumber bukti ditolak. Lengkap → tersimpan, bukti bisa diperbesar, satpam dapat notifikasi & bisa melihat buktinya. | |
| P-12 | Catat 2 temuan aspek C berat (T-11 −20 + T-10 −10) untuk satu satpam. | Skor aspek **C = 0** (tidak minus, walau potongan 30). Total = **80 → kategori B** (bukan 70), karena aspek lain tetap penuh. | |
| P-12b | Tambah T-03 mangkir (−20, aspek A) untuk satpam yang sama. | A = 0, total = **60 → kategori C**, tindak lanjut "Teguran tertulis dan pembinaan oleh manajemen" | |
| P-13 | Satpam: menu **Nilai** → temuan → **Ajukan klarifikasi** (isi < 10 huruf, lalu ≥ 10). | < 10 ditolak; terkirim → status "Menunggu keputusan General Manager". Tombol klarifikasi hilang (hanya sekali). | |
| P-14 | Superadmin: **Klarifikasi menunggu keputusan** → **Putuskan** → Kurangi (poin baru ≥ poin lama, lalu lebih kecil) / Batalkan; alasan < 10 huruf. | Poin tak valid & alasan pendek ditolak. Setelah tersimpan: nilai satpam naik, satpam dapat notifikasi, keputusan tampil di rincian. | |
| P-15 | Coba klarifikasi temuan yang dicatat **lebih dari 3 hari** lalu. | Ditolak: "dianggap diterima". | |
| P-16 | **Pengaturan → penilaian.masa_adaptasi_sampai** isi tanggal; catat temuan sebelum tanggal itu. Lalu kosongkan lagi. | Temuan tercatat **0 poin** (label "Masa adaptasi"). | |
| P-17 | Setelah **25 Des 2026** (periode berakhir): **Tutup buku** (saat masih ada klarifikasi menunggu, lalu setelah diputuskan). | Ditolak bila ada klarifikasi; berhasil → nilai, kategori, peringkat terkunci; temuan baru/keputusan untuk periode itu ditolak; periode baru semua 100. | |

## R. Riwayat — filter, cari nama, CRUD dengan jejak (Superadmin)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| R-01 | Menu **Riwayat** → Absensi → **Hari ini / Minggu ini / Bulan ini / Tanggal**. | Daftar & keterangan rentang berubah (Minggu = Senin–Minggu, Bulan = tgl 1–akhir). Tanggal: pilih tanggal di kalender. | |
| R-02 | Ketik sebagian nama satpam di kolom **Cari nama satpam** (mis. "rob"). | Hanya baris Pak Robby yang tampil. | |
| R-03 | Baris absen → **Ubah** → ganti jam (mis. jadi lebih telat) → tanpa alasan, lalu dengan alasan ≥ 10 huruf. | Tanpa alasan ditolak. Tersimpan: baris bertanda **dikoreksi**, status terlambat dihitung ulang, nilai satpam di Penilaian ikut berubah (T-01 ↔ T-02). | |
| R-04 | Baris yang sama → **Jejak**. | Tampil: Dikoreksi, jam lama → jam baru, siapa, kapan, alasan. | |
| R-05 | Baris → **Hapus** (isi alasan). | Hilang dari daftar; temuan berpoinnya dibatalkan (cek Penilaian). | |
| R-06 | Centang **Tampilkan yang dibatalkan** → baris tadi → **Pulihkan**. | Tampil lagi, temuan berpoin kembali. Jejak: UBAH → BATAL → PULIH. | |
| R-07 | Absensi → **Tambah** → pilih satpam + tanggal + shift yang tercatat mangkir → MASUK, jam, alasan. | Tersimpan bertanda **manual** (tanpa foto); jadwal tidak lagi mangkir; temuan T-03 −20 dibatalkan. Absen masuk ganda ditolak. | |
| R-08 | Laporan → **Tambah** → pilih slot yang belum ada laporannya (mis. terlewat) → waktu, alasan. | Tersimpan; slot jadi Tepat waktu/Terlambat; T-06 (−5) diganti T-05 (−2) bila terlambat. | |
| R-09 | Kendala → **Tambah**; lalu **Ubah** jenisnya. | Tersimpan & terkoreksi, keduanya tercatat di Jejak. | |
| R-10 | Patroli / Serah terima. | Tidak ada tombol Tambah (wajib foto di lokasi); Ubah narasi/angka & Hapus tersedia. | |
| R-11 | Login satpam → buka `/admin` atau panggil fitur riwayat. | Ditolak — CRUD riwayat hanya Superadmin. | |

## E2. Ekspor Excel absensi (penggajian)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| X-01 | Riwayat → **Absensi** → **Ekspor Excel**. | Lembar terbuka; rentang bawaan = periode berjalan 26–25; daftar satpam terisi. | |
| X-02 | Pilih **Periode lalu / Bulan ini / Bulan lalu**, lalu ubah tanggal manual. | Tanggal Dari–Sampai berubah sesuai pilihan; ubah manual → pilihan jadi "Pilih tanggal sendiri". | |
| X-03 | **Unduh Excel** (semua satpam). | Berkas `absensi-satpam-<dari>-sd-<sampai>.xlsx` dengan 3 sheet: **Rekap**, **Detail Harian**, **Matriks**. | |
| X-04 | Cocokkan sheet Rekap dengan Riwayat untuk 1 satpam. | Shift terjadwal, hadir (L/P/M), jam kerja, terlambat (kali & total menit), mangkir, libur/sakit/izin/cuti, absen manual sesuai. Baris TOTAL menjumlah semua. | |
| X-05 | Koreksi jam absen di Riwayat (R-03), ekspor lagi. | Rekap & Detail memakai jam hasil koreksi; Keterangan "jam dikoreksi Superadmin". Data yang dihapus (dibatalkan) tidak dihitung. | |
| X-06 | Pilih satu satpam → Unduh. | Hanya satpam itu; nama berkas berakhiran `-<username>.xlsx`. | |
| X-07 | Rentang > 93 hari / Dari setelah Sampai. | Ditolak dengan pesan jelas. | |

## T. Tahap 3 — SP, rekap Excel kinerja, statistik cek, tutup gerbang

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| T-01 | Patroli **Pos 1** pukul **14.00** atau **02.00**. | Kotak kuning **Tutup gerbang** di layar patroli. Patroli 08.00/20.00 dan Pos 2 tidak menampilkannya. | |
| T-02 | Superadmin → **Cek Kehadiran** → Statistik: ganti rentang (periode berjalan / periode lalu / 7 hari / tanggal sendiri). | Per satpam: jumlah, direspons, terlewat, % respons, rata-rata/tercepat/terlama, di luar area; total di atas. **Riwayat** pada baris = saring daftar cek satpam itu. | |
| T-03 | Catat 1 temuan ringan (mis. T-17) untuk satu satpam → menu **Sanksi & SP**. | Rekomendasi **Teguran lisan** + dasar temuannya. Temuan ringan ke-2 → **Teguran tertulis**; ke-3 dalam periode → **SP 1** ("ringan ke-3 → dihitung sedang"). | |
| T-04 | **Catat** dari rekomendasi SP 1: tanpa nomor → simpan; lalu isi nomor, tanggal, unggah PDF/foto surat. | Tanpa nomor ditolak. Tersimpan: **berlaku 6 bulan** otomatis, status Berlaku, rekomendasi hilang. Satpam dapat notifikasi; di menu **Nilai** satpam ada kartu SP + **Lihat surat**. | |
| T-05 | Catat temuan sedang (mis. T-12) untuk satpam yang sama saat SP 1 berlaku. | Rekomendasi naik ke **SP 2** (+ usulan potong gaji 10%). | |
| T-06 | Catat SP dengan potong gaji 45%, lalu catatan lain di bulan sama dengan 10%. | Yang kedua ditolak: maksimal 50% per bulan (BR-20). | |
| T-07 | Baris SP → **Unggah/Ganti** surat (coba berkas .txt, lalu PDF). Lalu **Batalkan** (alasan). | .txt ditolak. Batal: hilang dari daftar; centang **Tampilkan yang dibatalkan** → tampil berstatus Dibatalkan. | |
| T-08 | Setelah tutup buku: satpam kategori **C** / **D**. | Rekomendasi: C → teguran tertulis; D (atau C dua periode) → SP naik satu tingkat. | |
| T-09 | Penilaian Kinerja → pilih periode → **Ekspor Excel**. | `rekap-kinerja-YYYY-MM.xlsx`: **Rekap Kinerja** (nilai & peringkat = tutup buku, aspek A–E, laporan tepat/terlambat/tidak dikirim, laporan tertunda, cek kehadiran, SP berlaku, tindak lanjut), **Temuan**, **SP & Teguran**. | |

## S. Penyederhanaan Superadmin (29 Nov 2026)

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| S-01 | Catat temuan tanpa sumber bukti & uraian; Putuskan temuan tanpa catatan; Jadikan temuan dari tinjauan tanpa catatan; ubah/hapus Riwayat tanpa catatan. | Semua tersimpan. Jejak/keputusan tertulis "Tanpa catatan". Pilihan catatan sekali ketuk bisa dipakai. | |
| S-02 | Penilaian → rincian satpam yang nilainya < 100 → **Kembalikan ke 100**. | Nilai jadi 100; temuan tetap tampil berstatus Dibatalkan; satpam dapat notifikasi. Toast punya tombol **Urungkan**. | |
| S-03 | Tekan **Urungkan** (di toast atau di rincian). | Semua temuan berlaku lagi dengan poin persis seperti sebelumnya. Urungkan kedua kali ditolak. | |
| S-04 | Panel admin: sidebar & menu HP. | Tidak ada lagi item "Tampilan"; ganti tema lewat ikon matahari/bulan di navbar atas (semua ukuran layar). | |
| S-06 | Panel admin baru: menu **Beranda · Kinerja · Bukti · Tim · Atur**, sub-menu di atas konten. Coba di HP & laptop, terang & gelap. | Tidak ada elemen bertumpuk; navigasi bawah tidak menutupi konten paling bawah; kartu muncul dengan animasi halus. | |
| S-07 | Beranda → **Perlu tindakan**: Terima / Jadikan temuan / Batalkan poin / Tetap / Catat SP / Tandai dibaca. | Item hilang dengan animasi dan data diperbarui; "Terima yang wajar" menerima semua absen/cek di luar area ≤ 300 m sekaligus. | |
| S-08 | Satpam absen dari luar pos (mis. 400 m). | Absen tercatat biasa, **tanpa** pesan "di luar area" di HP, tidak masuk Antrean Tinjauan. Superadmin → Riwayat → Absensi → **Detail**: foto masuk/pulang, jarak dari Pos 1, tombol Google Maps. | |
| S-09 | Satpam → Notifikasi → **Bersihkan**. Superadmin → Tim → Pengguna → **Bersihkan notifikasi satpam** / detail satpam → Bersihkan. | Daftar kosong; jumlah notifikasi di detail satpam jadi 0. Teks notifikasi pendek & jelas (tanpa "â‰¤" / kode T-xx di depan). | |
| S-10 | Tinjauan → **Jadikan temuan** → tekan **Urungkan** di toast. Ulangi untuk Picu cek kehadiran, Batalkan SP, Nonaktifkan akun. | Aksi langsung jalan tanpa dialog; Urungkan mengembalikan keadaan (temuan batal, notifikasi satpam ditarik). | |
| S-11 | HP Android (Chrome) → Pengaturan → **Aktifkan notifikasi**, lalu picu cek kehadiran dari panel. | Notifikasi push muncul walau aplikasi tertutup. iPhone: hanya lewat Safari → Tambahkan ke Layar Utama. | |
| S-05 | Buka `/mockup/admin` (terang & gelap). | Mockup tampilan baru: Perlu tindakan, Bertugas sekarang, Kehadiran 7 hari, Hari ini, Terbaik, Nilai satpam. | |

## N. Navigasi bawah

| ID | Langkah | Hasil yang diharapkan | Hasil |
|---|---|---|---|
| N-01 | Di HP, tekan & tahan lalu lepas tiap tombol bar bawah (satpam & Superadmin). | Tombol, ikon, dan bar **tidak bergeser/mengecil**; hanya warna berubah dan penanda menu aktif muncul. | |

---

## H. Naskah demo singkat (±15 menit, ke tim)

1. **Konsep (1 mnt)** — buka `/panduan` bagian 1: "5 langkah satpam" dan 2 peran.
2. **Jadwal (2 mnt)** — Superadmin → Jadwal → Desember 2026 = PDF (B-01).
3. **Satpam masuk (3 mnt)** — HP satpam: Absen masuk → status Jaga pos + checklist (C-03); laptop: dashboard berubah (C-04).
4. **Patroli (4 mnt)** — Mulai patroli langsung → foto beberapa titik → tunjukkan tombol terkunci → selesaikan (C-06…C-10). Dashboard: status PATROLI lalu kembali.
5. **Cek kehadiran (2 mnt)** — picu dari laptop → layar merah di HP → jawab (C-13, C-14).
6. **Pergantian & pulang (2 mnt)** — tunjukkan Laporan Akhir → Absen Pulang langsung (D-02, D-03) dan Terima serah terima (D-04).
7. **Bukti (1 mnt)** — Riwayat patroli 13 foto + Foto per Unit A1 (C-11, C-12).
8. **Nilai (3 mnt)** — Satpam: kartu Nilai saya (P-01). Superadmin: Catat temuan dengan bukti (P-11) → nilai satpam turun di Dashboard → satpam ajukan klarifikasi (P-13) → GM Putuskan (P-14).

> Demo paling mudah dilakukan saat pergantian **Jum 27 Nov 07.00–08.30** (bagian D) atau **malam ini mulai 19.00** dengan Robby (bagian C).

## I. Mencatat temuan bug
Untuk setiap ✗ catat: **ID test case, akun, jam, apa yang terjadi, tangkapan layar**. Kirim ke pengembang.

---
*Data contoh November sudah dihapus (backup: `writable/backup/urbanguard-sebelum-hapus-contoh-20261126-1504.sql`). Jadwal uji 26–30 Nov dapat dihapus kapan saja tanpa memengaruhi Desember.*
