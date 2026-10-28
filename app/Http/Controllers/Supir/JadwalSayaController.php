<?php

namespace App\Http\Controllers\Supir;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Placeholder Jadwal Hari Ini (F-06). Implementasi penuh menyusul (lihat
 * docs/09-rencana-sprint-dan-prompt.md Prompt 2.5).
 */
class JadwalSayaController extends Controller
{
    public function index(): View
    {
        return view('supir.jadwal');
    }
}
