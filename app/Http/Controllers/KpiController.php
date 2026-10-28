<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * Placeholder KPI Dashboard (F-10), dapat diakses Admin dan Pemilik.
 * Implementasi penuh menyusul (lihat docs/09-rencana-sprint-dan-prompt.md Prompt 4.1).
 */
class KpiController extends Controller
{
    public function index(): View
    {
        return view('kpi.index');
    }
}
