<?php

/**
 * The goal of this file is to allow developers a location
 * where they can overwrite core procedural functions and
 * replace them with their own. This file is loaded during
 * the bootstrap process and is called during the framework's
 * execution.
 *
 * This can be looked at as a `master helper` file that is
 * loaded early on, and may also contain additional functions
 * that you'd like to use throughout your entire application
 *
 * @see: https://codeigniter.com/user_guide/extending/common.html
 */

if (! function_exists('aset')) {
    /**
     * URL aset statis + penanda versi (waktu ubah berkas). Mencegah HP memakai CSS/JS lama dari cache
     * (service worker / browser) bersama HTML baru — tiap berkas berubah, URL-nya ikut berubah.
     */
    function aset(string $path): string
    {
        $f = FCPATH . ltrim($path, '/');

        return $path . (is_file($f) ? '?v=' . filemtime($f) : '');
    }
}
