<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JadwalRute;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * Notifikasi sisa kuota untuk admin (lonceng di topbar, docs/07-antarmuka.md).
 *
 * Lonceng membuka panel berisi notifikasi terbaru; halaman index menampilkan
 * seluruh notifikasi.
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

    /**
     * Buka satu notifikasi dari panel lonceng: tandai dibaca, lalu menuju
     * halaman Realisasi & Pengalihan pada tanggal jadwalnya.
     */
    public function buka(Request $request, string $id): RedirectResponse
    {
        /** @var DatabaseNotification $notif */
        $notif = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notif->markAsRead();

        $tanggal = self::tanggalNotifikasi($notif);

        if ($tanggal !== null) {
            return redirect()->route('admin.pengalihan.index', ['tanggal' => $tanggal]);
        }

        return redirect()->route('admin.notifikasi.index');
    }

    /**
     * Tandai seluruh notifikasi admin yang login sebagai sudah dibaca.
     */
    public function bacaSemua(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', 'Semua notifikasi ditandai sudah dibaca.');
    }

    /**
     * Tanggal jadwal yang terkait notifikasi (dari data notifikasi atau jadwal).
     */
    public static function tanggalNotifikasi(DatabaseNotification $notif): ?string
    {
        $tanggal = $notif->data['tanggal'] ?? null;

        if ($tanggal === null && ! empty($notif->data['id_jadwal'])) {
            $tanggal = JadwalRute::query()
                ->find((int) $notif->data['id_jadwal'])?->tanggal?->toDateString();
        }

        return $tanggal;
    }
}
