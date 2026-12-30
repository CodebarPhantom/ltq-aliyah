<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

/**
 * Peserta yang hanya boleh absen diarahkan ke /absen setelah login, selain itu ke Beranda.
 * URL tujuan sebelum login (intended) tetap diutamakan.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request)
    {
        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        $user = Auth::user();
        $default = $user && $user->isAttendanceOnly() ? route('absen.index') : url('/dashboard');

        return redirect()->intended($default);
    }
}
