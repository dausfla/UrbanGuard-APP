<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// ---- Halaman PWA (shell) ----
$routes->get('/', 'Web\Shell::satpam');
$routes->get('admin', 'Web\Shell::admin');
$routes->get('panduan', 'Web\Shell::panduan');
if (ENVIRONMENT !== 'production') { // contoh tampilan, tidak dibuka di server sungguhan
    $routes->get('mockup/admin', 'Web\Shell::mockupAdmin');
}
$routes->get('offline', 'Web\Shell::offline');

// ---- API v1 ----
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api'], static function ($routes) {
    $routes->get('waktu', 'AuthController::waktu');
    $routes->post('push/bukti', 'AuthController::pushBukti', ['filter' => 'throttle:120']); // laporan service worker (bertanda tangan, tanpa sesi)
    $routes->get('arsip/(:num)/unduh/([0-9a-f]{48})', 'ArsipController::unduh/$1/$2', ['filter' => 'throttle:60']); // tautan sementara bertoken
    $routes->post('auth/login', 'AuthController::login', ['filter' => 'throttle:20']);

    // Boleh walau sesi idle > 12 jam (untuk memasukkan password ulang)
    $routes->group('', ['filter' => 'auth:allowidle'], static function ($routes) {
        $routes->post('auth/unlock', 'AuthController::unlock', ['filter' => 'throttle:20']);
        $routes->post('auth/logout', 'AuthController::logout');
        $routes->get('auth/me', 'AuthController::me');
    });

    // Semua peran
    $routes->group('', ['filter' => 'auth'], static function ($routes) {
        $routes->get('berkas/(:num)', 'BerkasController::show/$1');
        $routes->get('pengguna/(:num)/foto', 'BerkasController::fotoProfil/$1');
    });

    // ---- SATPAM: tanpa gerbang cek kehadiran ----
    $routes->group('satpam', ['filter' => ['auth', 'role:SATPAM']], static function ($routes) {
        $routes->get('beranda', 'SatpamController::beranda');
        $routes->post('cek-kehadiran/(:num)/respons', 'SatpamController::cekRespons/$1');
        $routes->get('jadwal', 'SatpamController::jadwalSaya');
        $routes->get('notifikasi', 'SatpamController::notifikasi');
        $routes->get('nilai', 'SatpamController::nilai');
        $routes->post('notifikasi/baca', 'SatpamController::notifikasiBaca');
        $routes->post('notifikasi/bersihkan', 'SatpamController::notifikasiBersihkan');
        $routes->post('push/subscribe', 'SatpamController::pushSubscribe');
        $routes->post('push/lepas', 'SatpamController::pushLepas');
        $routes->post('push/tes', 'SatpamController::pushTes', ['filter' => 'throttle:10']);
        $routes->get('push/status', 'SatpamController::pushStatus');
        $routes->post('cek-kehadiran/(:num)/tampil', 'SatpamController::cekTampil/$1');
    });

    // ---- SATPAM: diblokir selama cek kehadiran aktif (423) ----
    $routes->group('satpam', ['filter' => ['auth', 'role:SATPAM', 'cekgate']], static function ($routes) {
        $routes->post('absen/masuk', 'SatpamController::absenMasuk');
        $routes->post('absen/pulang', 'SatpamController::absenPulang');

        $routes->post('patroli/mulai', 'SatpamController::patroliMulai');
        $routes->get('patroli/(:num)', 'SatpamController::patroliDetail/$1');
        $routes->post('patroli/(:num)/foto', 'SatpamController::patroliFoto/$1');
        $routes->post('patroli/(:num)/selesai', 'SatpamController::patroliSelesai/$1');

        $routes->get('laporan', 'SatpamController::laporanSaya');
        $routes->post('laporan/(:num)/catatan', 'SatpamController::laporanCatatan/$1');
        $routes->post('kendala', 'SatpamController::kendala');
        $routes->post('temuan/(:num)/klarifikasi', 'SatpamController::klarifikasi/$1');

        $routes->get('serah-terima', 'SatpamController::serahTerimaAktif');
        $routes->post('serah-terima', 'SatpamController::serahTerimaKirim');
        $routes->post('serah-terima/(:num)/konfirmasi', 'SatpamController::serahTerimaKonfirmasi/$1');
    });

    // ---- SUPERADMIN: monitoring (dashboard, jadwal, tinjauan, dst.) ----
    $routes->group('admin', ['filter' => ['auth', 'role:SUPERADMIN']], static function ($routes) {
        $routes->post('berkas/(:num)/putar', 'BerkasController::putar/$1');
        // Arsip patroli
        $routes->get('arsip', 'ArsipController::daftar');
        $routes->post('arsip', 'ArsipController::buat');
        $routes->post('arsip/(:num)/tautan', 'ArsipController::tautan/$1');
        $routes->post('arsip/(:num)/hapus-foto', 'ArsipController::hapusFoto/$1');
        // Penilaian kinerja (PRD §13)
        $routes->get('penilaian', 'PenilaianController::rekap');
        $routes->get('penilaian/(:num)', 'PenilaianController::detail/$1');
        $routes->post('penilaian/tutup', 'PenilaianController::tutup');
        $routes->post('penilaian/(:num)/kembalikan', 'PenilaianController::kembalikan/$1');
        $routes->post('penilaian/kembalikan/(:num)/urungkan', 'PenilaianController::urungkan/$1');
        $routes->post('temuan', 'PenilaianController::catat');
        $routes->post('temuan/(:num)/keputusan', 'PenilaianController::putuskan/$1');
        // Sanksi & SP (FR-42), rekap Excel penilaian (FR-46)
        $routes->get('sanksi', 'SanksiController::ringkasan');
        $routes->post('sanksi', 'SanksiController::catat');
        $routes->post('sanksi/(:num)/surat', 'SanksiController::surat/$1');
        $routes->post('sanksi/(:num)/batal', 'SanksiController::batal/$1');
        $routes->post('sanksi/(:num)/pulih', 'SanksiController::pulih/$1');
        $routes->get('ekspor/penilaian', 'AdminController::eksporPenilaian');
        $routes->get('dashboard', 'AdminController::dashboard');
        $routes->get('jadwal', 'AdminController::jadwal');
        $routes->put('jadwal', 'AdminController::jadwalSet');
        $routes->post('jadwal/impor', 'AdminController::jadwalImpor');
        $routes->get('jadwal/template', 'AdminController::jadwalTemplate');
        $routes->post('cek-kehadiran', 'AdminController::cekManual');
        $routes->post('cek-kehadiran/(:num)/batal', 'AdminController::cekBatal/$1');
        $routes->get('cek-kehadiran', 'AdminController::cekRiwayat');
        $routes->get('cek-kehadiran/kesiapan', 'AdminController::cekKesiapan');
        $routes->put('cek-kehadiran/kesiapan/(:num)', 'AdminController::cekKecualikan/$1');
        $routes->get('cek-kehadiran/statistik', 'AdminController::cekStatistik');
        $routes->get('foto-unit', 'AdminController::fotoUnit');
        $routes->get('unit', 'AdminController::unitDaftar');
        $routes->get('ekspor/absensi', 'AdminController::eksporAbsensi');
        $routes->get('absensi/jadwal/(:num)', 'AdminController::absensiDetail/$1');
        $routes->get('riwayat-opsi', 'AdminController::riwayatOpsi');
        $routes->get('riwayat/(:segment)', 'AdminController::riwayat/$1');
        $routes->post('riwayat/(:segment)', 'AdminController::riwayatTambah/$1');
        $routes->put('riwayat/(:segment)/(:num)', 'AdminController::riwayatUbah/$1/$2');
        $routes->post('riwayat/(:segment)/(:num)/batal', 'AdminController::riwayatBatal/$1/$2');
        $routes->post('riwayat/(:segment)/(:num)/pulih', 'AdminController::riwayatPulih/$1/$2');
        $routes->get('riwayat/(:segment)/(:num)/jejak', 'AdminController::riwayatJejak/$1/$2');
        $routes->get('patroli/(:num)', 'AdminController::patroliDetail/$1');
        $routes->get('tinjauan', 'AdminController::tinjauan');
        $routes->post('tinjauan/(:segment)/(:num)', 'AdminController::tinjauanPutus/$1/$2');
        $routes->post('tinjauan/(:segment)/(:num)/urungkan', 'AdminController::tinjauanUrungkan/$1/$2');
        $routes->post('jadwal/(:num)/pulang-override', 'AdminController::pulangOverride/$1');
    });

    // ---- SUPERADMIN ----
    $routes->group('superadmin', ['filter' => ['auth', 'role:SUPERADMIN']], static function ($routes) {
        $routes->get('pengguna', 'SuperadminController::pengguna');
        $routes->post('pengguna', 'SuperadminController::penggunaBuat');
        $routes->get('pengguna/(:num)', 'SuperadminController::penggunaDetail/$1');
        $routes->delete('pengguna/(:num)', 'SuperadminController::penggunaHapus/$1');
        $routes->post('pengguna/(:num)/foto', 'SuperadminController::fotoSimpan/$1');
        $routes->delete('pengguna/(:num)/foto', 'SuperadminController::fotoHapus/$1');
        $routes->put('pengguna/(:num)', 'SuperadminController::penggunaUbah/$1');
        $routes->post('pengguna/(:num)/reset-perangkat', 'SuperadminController::perangkatReset/$1');
        $routes->post('pengguna/(:num)/notifikasi/bersihkan', 'SuperadminController::notifikasiBersihkan/$1');
        $routes->post('notifikasi/bersihkan', 'SuperadminController::notifikasiBersihkan');
        $routes->get('pengaturan', 'SuperadminController::pengaturan');
        $routes->put('pengaturan', 'SuperadminController::pengaturanSet');

        // Rute patroli & unit, katalog temuan/poin, aturan cek acak (FR-48)
        $routes->get('rute', 'KonfigurasiController::rute');
        $routes->post('rute/titik', 'KonfigurasiController::ruteTambah');
        $routes->put('rute/titik/(:num)', 'KonfigurasiController::ruteUbah/$1');
        $routes->delete('rute/titik/(:num)', 'KonfigurasiController::ruteHapus/$1');
        $routes->put('rute/pos/(:num)/urutan', 'KonfigurasiController::ruteUrutan/$1');
        $routes->get('inventaris', 'KonfigurasiController::inventaris');
        $routes->post('inventaris', 'KonfigurasiController::inventarisTambah');
        $routes->put('inventaris/pos/(:num)/urutan', 'KonfigurasiController::inventarisUrutan/$1');
        $routes->put('inventaris/(:num)', 'KonfigurasiController::inventarisUbah/$1');
        $routes->delete('inventaris/(:num)', 'KonfigurasiController::inventarisHapus/$1');
        $routes->get('katalog', 'KonfigurasiController::katalog');
        $routes->put('katalog/(:num)', 'KonfigurasiController::katalogUbah/$1');
        $routes->get('cek-aturan', 'KonfigurasiController::cekAturan');
        $routes->put('cek-aturan/(:segment)', 'KonfigurasiController::cekAturanUbah/$1');
    });
});
