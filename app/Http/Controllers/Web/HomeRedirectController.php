<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class HomeRedirectController extends Controller
{
    /** Halaman utama: peserta ke /absen, selain itu ke Beranda. */
    public function __invoke()
    {
        return Auth::user()->isAttendanceOnly()
            ? redirect()->route('absen.index')
            : redirect('/dashboard');
    }
}
