<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

/**
 * Placeholder Audit Log (F-09, F-12). Implementasi penuh menyusul (lihat
 * docs/09-rencana-sprint-dan-prompt.md Prompt 4.3).
 */
class AuditLogController extends Controller
{
    public function index(): View
    {
        return view('pemilik.audit.index');
    }
}
