<?php

namespace App\Controllers\Web;

use App\Controllers\BaseController;

/** Cangkang PWA. Semua data lewat /api/v1. */
class Shell extends BaseController
{
    public function satpam()
    {
        return view('satpam/shell');
    }

    public function admin()
    {
        return view('admin/shell');
    }

    /** Mockup tampilan baru panel Superadmin (data contoh statis, belum terhubung API). */
    public function mockupAdmin()
    {
        return view('mockup/admin');
    }

    public function panduan()
    {
        return view('panduan');
    }

    public function offline()
    {
        return $this->response->setBody('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title><body style="font-family:sans-serif;text-align:center;padding:3rem"><h2>Tidak ada sinyal</h2><p>Sambungkan internet lalu muat ulang.</p>');
    }
}
