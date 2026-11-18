<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daftar notifikasi sisa kuota untuk admin (docs/07-antarmuka.md topbar).
 */
class NotifikasiController extends Controller
{
    public function index(Request $request): View
    {
        $pengguna = $request->user();

        // Membuka halaman notifikasi berarti seluruh notifikasi sudah dibaca.
        $pengguna->unreadNotifications()->update(['read_at' => now()]);

        $notifikasi = $pengguna->notifications()
            ->latest()
            ->paginate(20);

        return view('admin.notifikasi.index', compact('notifikasi'));
    }
}
