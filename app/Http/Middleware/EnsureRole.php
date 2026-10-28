<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware RBAC: memastikan pengguna login, berstatus aktif, dan memiliki
 * salah satu peran yang diizinkan. Dipakai lewat alias 'role' (lihat
 * docs/06-keamanan.md bagian 1), contoh: ->middleware('role:admin,pemilik').
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || $user->status !== 'aktif' || ! in_array($user->role, $roles, true)) {
            abort(403, 'Anda tidak memiliki akses ke halaman ini.');
        }

        return $next($request);
    }
}
