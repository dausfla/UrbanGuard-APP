-- =====================================================================
-- SEED: Proyek Casa Nawasena (PRD §5.1, §8, §15.1)
-- ! Koordinat, daftar unit, dan URUTAN RUTE adalah PLACEHOLDER sampai
-- ! Product Owner mengonfirmasi (PRD §15.1 butir 6 & 7). Ubah via Pengaturan.
-- ! Akun Superadmin/Admin/Satpam dibuat lewat `php spark ug:seed-users`
-- ! (password di-hash di PHP; tidak ditaruh di SQL).
-- =====================================================================
SET NAMES utf8mb4;
SET @p := NULL;

INSERT INTO proyek (kode, nama, pusat_lat, pusat_lng, radius_m)
VALUES ('CASA', 'Casa Nawasena', -6.5674757, 106.7299187, 150);   -- Pos 1: pin Google Maps "Kost Putri Casa Nawasena - IPB Dramaga Bogor" (https://maps.app.goo.gl/YhYh9DTNvzD6UrJT8)
SET @p := LAST_INSERT_ID();

INSERT INTO pos (proyek_id, kode, nama, urutan_patroli) VALUES
 (@p, 'POS1', 'Pos 1 (Gerbang Utama)', 1),
 (@p, 'POS2', 'Pos 2 (Akses Makam/Warga)', 2);
SET @pos1 := (SELECT id FROM pos WHERE proyek_id=@p AND kode='POS1');
SET @pos2 := (SELECT id FROM pos WHERE proyek_id=@p AND kode='POS2');

-- Unit (10 di Pos 1, 9 di Pos 2)
INSERT INTO unit (proyek_id, pos_id, kode) VALUES
 (@p,@pos1,'A1'),(@p,@pos1,'A2'),(@p,@pos1,'A3'),(@p,@pos1,'A4'),(@p,@pos1,'A5'),(@p,@pos1,'A6'),
 (@p,@pos1,'B7'),(@p,@pos1,'B8'),(@p,@pos1,'B9'),(@p,@pos1,'B1'),
 (@p,@pos2,'B10'),(@p,@pos2,'B11'),(@p,@pos2,'B12'),(@p,@pos2,'B12A'),(@p,@pos2,'B14'),
 (@p,@pos2,'C15'),(@p,@pos2,'C16'),(@p,@pos2,'C17'),(@p,@pos2,'C18');

-- Titik foto Pos 1 (13) — urutan 4..13 = urutan penulisan di PRD, BELUM urutan rute fisik.
INSERT INTO titik_foto (proyek_id, pos_id, tipe, nama, urutan_rute) VALUES
 (@p,@pos1,'SWAFOTO_POS','Swafoto berseragam di gerbang',1),
 (@p,@pos1,'PERIMETER_LUAR','Perimeter luar',2),
 (@p,@pos1,'AREA','Communal parking',3);
INSERT INTO titik_foto (proyek_id, pos_id, tipe, nama, unit_id, urutan_rute)
SELECT @p, @pos1, 'UNIT', CONCAT('Tampak depan ', u.kode), u.id,
       3 + FIELD(u.kode,'A1','A2','A3','A4','A5','A6','B7','B8','B9','B1')
FROM unit u WHERE u.pos_id=@pos1;

-- Titik foto Pos 2 (13)
INSERT INTO titik_foto (proyek_id, pos_id, tipe, nama, urutan_rute) VALUES
 (@p,@pos2,'SWAFOTO_POS','Swafoto berseragam di akses makam/warga',1),
 (@p,@pos2,'PERIMETER_LUAR','Perimeter luar',2),
 (@p,@pos2,'AREA','Area kolam',3),
 (@p,@pos2,'AREA','Commercial area (Warung Casa & kantor)',4);
INSERT INTO titik_foto (proyek_id, pos_id, tipe, nama, unit_id, urutan_rute)
SELECT @p, @pos2, 'UNIT', CONCAT('Tampak depan ', u.kode), u.id,
       4 + FIELD(u.kode,'B10','B11','B12','B12A','B14','C15','C16','C17','C18')
FROM unit u WHERE u.pos_id=@pos2;

-- Template slot laporan (FR-21): P=3, M=3, L=5
INSERT INTO template_slot (proyek_id, kode_shift, jenis, jam, hari_offset, patroli, pos1_dulu) VALUES
 (@p,'P','AWAL','08:00:00',0,1,0),(@p,'P','AREA','14:00:00',0,1,1),(@p,'P','AKHIR','20:00:00',0,0,0),
 (@p,'M','AWAL','20:00:00',0,1,0),(@p,'M','AREA','02:00:00',1,1,1),(@p,'M','AKHIR','08:00:00',1,0,0),
 (@p,'L','AWAL','08:00:00',0,1,0),(@p,'L','AREA','14:00:00',0,1,1),(@p,'L','AREA','20:00:00',0,1,0),
 (@p,'L','AREA','02:00:00',1,1,1),(@p,'L','AKHIR','08:00:00',1,0,0);

-- Aspek penilaian (BR-17)
INSERT INTO aspek_penilaian (proyek_id, kode, nama, bobot) VALUES
 (@p,'A','Kehadiran, serah terima, dan cek kehadiran',20),(@p,'B','Laporan patroli dan laporan shift',30),
 (@p,'C','Jaga pos, patroli, dan tanggung jawab area',20),(@p,'D','Buku Paket dan buku tamu',15),
 (@p,'E','Respons instruksi, sikap, dan penampilan',15);

-- Katalog temuan = PRD §13.3 (dikonfirmasi PO 26 Nov 2026). Poin = pengurang. T-08 nonaktif: fitur izin rekan dihapus.
INSERT INTO katalog_temuan (proyek_id, kode, nama, deteksi, aspek, poin, tingkat, usulan, aktif) VALUES
 (@p,'T-01','Terlambat ≤ 15 menit dari jam mulai shift (dicatat)','OTOMATIS','A',0,'RINGAN',0,1),
 (@p,'T-02','Terlambat > 15 menit','OTOMATIS','A',5,'RINGAN',0,1),
 (@p,'T-03','Mangkir (tidak absen 2 jam tanpa izin)','OTOMATIS','A',20,'BERAT',0,1),
 (@p,'T-04','Serah terima tidak dikonfirmasi dalam 15 menit (petugas baru)','OTOMATIS','A',3,'RINGAN',0,1),
 (@p,'T-05','Laporan terlambat (lewat 1 jam dari jam lapor), per laporan','OTOMATIS','B',2,'RINGAN',0,1),
 (@p,'T-06','Laporan tidak dikirim / patroli tidak dilakukan, per laporan','OTOMATIS','B',5,'SEDANG',0,1),
 (@p,'T-07','Patroli lebih dari 30 menit','OTOMATIS','C',2,'RINGAN',0,1),
 (@p,'T-08','Tidak merespons permintaan izin rekan dalam 10 menit','OTOMATIS','C',3,'RINGAN',0,0),
 (@p,'T-09','Absen di luar area yang setelah ditinjau tidak dapat diterima','MANUAL_DARI_ANTREAN','A',5,'RINGAN',0,1),
 (@p,'T-10','Tidak berada di pos / pos ditinggal tanpa izin, atau kedua pos kosong','MANUAL','C',10,'BERAT',0,1),
 (@p,'T-11','Kedapatan tidur saat bertugas','MANUAL','C',20,'BERAT',0,1),
 (@p,'T-12','Tidak memberhentikan atau menanyai orang/kendaraan yang masuk','MANUAL','C',5,'SEDANG',0,1),
 (@p,'T-13','Membiarkan driver atau penjemput masuk gedung/koridor','MANUAL','C',10,'BERAT',0,1),
 (@p,'T-14','Catatan Buku Paket atau buku tamu kosong/tidak lengkap, per temuan','MANUAL','D',3,'RINGAN',0,1),
 (@p,'T-15','Paket hilang karena tidak dicatat','MANUAL','D',15,'BERAT',0,1),
 (@p,'T-16','Instruksi manajemen tidak dibalas atau tidak dijalankan tanpa alasan sah','MANUAL','E',5,'SEDANG',0,1),
 (@p,'T-17','Seragam tidak lengkap, sikap tidak sopan, atau aduan penghuni yang terbukti','MANUAL','E',3,'RINGAN',0,1),
 (@p,'T-18','Laporan palsu (foto atau isi tidak sesuai kenyataan, akun orang lain)','MANUAL','B',5,'BERAT',0,1),
 (@p,'T-19','Pelanggaran sangat berat (Bagian 14) — sanksi langsung, tanpa poin','MANUAL',NULL,0,'SANGAT_BERAT',0,1),
 (@p,'T-20','Tidak merespons cek kehadiran dalam 10 menit','OTOMATIS','A',5,'SEDANG',0,1),
 (@p,'T-21','Mengerjakan pekerjaan di area pos lain di luar ketentuan Bagian 5.3','MANUAL','C',5,'SEDANG',0,1);

-- Aturan cek kehadiran acak (BR-23): maks 2x/shift, rentang offset dari mulai shift
INSERT INTO cek_kehadiran_aturan (proyek_id, kode_shift, maks_per_shift, mulai_offset_menit, selesai_offset_menit) VALUES
 (@p,'P',2,60,660),(@p,'M',2,60,660),(@p,'L',2,60,1380);

-- Pengaturan dinamis (FR-48). nilai = JSON.
INSERT INTO pengaturan (proyek_id, kunci, nilai, deskripsi) VALUES
 (@p,'absen.buka_menit_sebelum',        '60',  'Absen masuk terbuka H-60 menit'),
 (@p,'absen.wajib_datang_menit',        '0',   'Batas tepat waktu = jam mulai shift dikurangi nilai ini (0 = tepat jam 08.00 / 20.00)'),
 (@p,'absen.terlambat_ringan_menit',    '15',  'T-01 bila <= nilai ini, selebihnya T-02'),
 (@p,'absen.mangkir_jam_setelah_mulai', '2',   'BR-04 (usulan)'),
 (@p,'absen.notif_belum_masuk_menit',   '30',  'FR-11'),
 (@p,'lokasi.wajib_area',             'false', 'Bila aktif: absen & cek kehadiran di luar radius ditandai dan masuk antrean tinjauan. Mati: lokasi hanya dicatat (lihat Detail absensi).'),
 (@p,'notifikasi.simpan_hari',         '14',  'Notifikasi lebih lama dari sekian hari dihapus otomatis'),
 (@p,'absen.pulang_otomatis_jam',      '2',   'Shift yang lupa absen pulang ditutup otomatis sekian jam setelah jam selesai (tercatat "tidak absen pulang")'),
 (@p,'patroli.maks_menit',              '30',  'Batas timer patroli (BR-09)'),
 (@p,'patroli.min_menit_tinjau',        '10',  'Di bawah ini ditandai tinjauan (usulan)'),
 (@p,'patroli.giliran_aktif',          '1',   '1 = giliran patroli aktif: hanya satu satpam patroli dalam satu waktu dan Pos 1 duluan (0 = mati)'),
 (@p,'patroli.pengingat_tutup_gerbang','["14:00","02:00"]', 'FR-20: jam patroli Pos 1 yang menampilkan pengingat tutup gerbang'),
 (@p,'offline.maks_tertunda_menit',     '240', 'FR-49: isian dari HP tanpa sinyal diterima bila waktu di HP paling lama sekian menit sebelum terkirim'),
 (@p,'laporan.batas_kirim_menit',       '60',  'BR-10'),
 (@p,'laporan.maks_terlambat_menit',    '180', 'USULAN: laporan masih bisa dikirim (berstatus Terlambat) sampai jam lapor + nilai ini'),
 (@p,'laporan.akhir_buka_menit_sebelum','60',  'Laporan akhir dibuka sekian menit sebelum shift selesai (lebih awal bila pengganti sudah absen masuk)'),
 (@p,'pengingat.sebelum_menit',        '10',  'Pengingat ke HP satpam sekian menit sebelum absen masuk, patroli, dan laporan akhir dibuka (0 = mati)'),
 (@p,'pengingat.hampir_telat_menit',    '10',  'Pengingat "hampir terlambat" sekian menit sebelum batas kirim patroli / shift selesai (0 = mati)'),
 (@p,'pengingat.patroli_belum_mulai_menit','15','Pengingat bila patroli belum dimulai sekian menit setelah jamnya (0 = mati)'),
 (@p,'serah_terima.pengingat_menit',    '15',  'FR-28'),
 (@p,'cek_kehadiran.batas_respons_menit','10', 'FR-53'),
 (@p,'notifikasi.wajib_absen',          '1',   '1 = notifikasi HP wajib aktif sebelum absen masuk (0 = tidak wajib). Pengecualian per satpam diatur di menu Cek Kehadiran'),
 (@p,'arsip.hapus_min_hari',           '0',   'Foto patroli baru boleh dihapus dari server setelah berumur sekian hari sejak akhir minggu arsip (0 = kapan saja setelah arsip dicocokkan)'),
 (@p,'arsip.simpan_zip_hari',          '7',   'File ZIP arsip dibersihkan otomatis dari server setelah sekian hari (foto aslinya tidak ikut terhapus)'),
 (@p,'keamanan.kunci_perangkat',     'true', 'FR-02: 1 akun satpam = 1 HP. Matikan (false) HANYA selama pengembangan/uji coba.'),
 (@p,'sesi.masa_hari',                  '30',  'FR-01'),
 (@p,'sesi.idle_jam_minta_password',         '12',  'FR-01: hanya Superadmin (satpam tidak diminta password ulang); 0 = mati'),
 (@p,'login.maks_gagal',                '5',   'NFR-05'),
 (@p,'login.kunci_menit',               '15',  'NFR-05'),
 (@p,'foto.maks_kb',                    '300', 'NFR-02'),
 (@p,'foto.retensi_hari_unit',          '90',  'NFR-06'),
 (@p,'foto.retensi_hari_lain',          '365', 'NFR-06'),
 (@p,'penilaian.masa_adaptasi_sampai',  'null','Isi tanggal go-live + 7 hari (§15.1 butir 8)'),
 (@p,'penilaian.periode_pertama',       '"2026-11-26"','§13.1: periode 26 s.d. 25; periode pertama mulai tanggal ini'),
 (@p,'klarifikasi.batas_hari',          '3',   '§13.2: batas mengajukan klarifikasi sejak temuan dicatat');

-- Inventaris pos (9 Des 2026): dicek tiap pergantian satpam di Laporan Akhir
INSERT INTO inventaris_pos (proyek_id, pos_id, nama, jumlah, urutan) VALUES
 (@p,@pos1,'Keranjang paket',4,1),
 (@p,@pos1,'Meja',1,2),
 (@p,@pos1,'Kursi',1,3),
 (@p,@pos1,'Senter besar',1,4),
 (@p,@pos1,'Buku log paket',1,5),
 (@p,@pos1,'Penggaris',1,6),
 (@p,@pos1,'APAR',1,7),
 (@p,@pos1,'Dispenser',1,8),
 (@p,@pos1,'Kipas',1,9),
 (@p,@pos1,'Kunci gerbang',1,10),
 (@p,@pos2,'Keranjang paket',3,1),
 (@p,@pos2,'Kipas',1,2),
 (@p,@pos2,'Tabung gas',5,3),
 (@p,@pos2,'Payung',1,4),
 (@p,@pos2,'Senter kecil',1,5),
 (@p,@pos2,'Meja',1,6),
 (@p,@pos2,'Kursi',2,7),
 (@p,@pos2,'Buku log paket',1,8),
 (@p,@pos2,'Kunci gerbang',1,9);
