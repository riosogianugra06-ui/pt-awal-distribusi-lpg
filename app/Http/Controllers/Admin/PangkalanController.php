<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Placeholder Data Master (F-02). Implementasi penuh menyusul (lihat
 * docs/09-rencana-sprint-dan-prompt.md Prompt 1.5).
 */
class PangkalanController extends Controller
{
    public function index(): View
    {
        return view('admin.pangkalan.index');
    }
}
