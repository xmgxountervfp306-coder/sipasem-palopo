<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\User;

class SipasemController extends Controller
{
    public function index()
    {
        return view('sipasem.index');
    }

    // Perbaikan Login agar tidak gagal karena spasi/huruf kapital
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $credentials = [
            'email' => strtolower(trim($request->email)),
            'password' => $request->password
        ];

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();
            return redirect()->route('home')->with('success', 'Berhasil masuk ke SIPASEM!');
        }

        return back()->withErrors([
            'login_error' => 'Email atau kata sandi tidak valid. Pastikan akun sudah di-seed di database.'
        ])->withInput();
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }

    // Menu Baru: Perbandingan Harga Bulan ke Bulan
    public function trenHarga(Request $request)
    {
        $komoditas = $request->get('komoditas', 'Beras Medium SPHP');

        // Ambil dari DB jika ada, atau pakai data default Palopo 2026
        $dataBulanan = DB::table('monthly_prices')
            ->where('komoditas', $komoditas)
            ->orderBy('bulan', 'asc')
            ->get();

        if ($dataBulanan->isEmpty()) {
            $dataBulanan = collect([
                (object)['nama_bulan' => 'Juli', 'harga_rata_rata' => 12200, 'het' => 12500],
                (object)['nama_bulan' => 'Agustus', 'harga_rata_rata' => 12300, 'het' => 12500],
                (object)['nama_bulan' => 'September', 'harga_rata_rata' => 12450, 'het' => 12500],
                (object)['nama_bulan' => 'Oktober', 'harga_rata_rata' => 12600, 'het' => 12500],
                (object)['nama_bulan' => 'November', 'harga_rata_rata' => 12550, 'het' => 12500],
                (object)['nama_bulan' => 'Desember', 'harga_rata_rata' => 12500, 'het' => 12500],
            ]);
        }

        return view('sipasem.tren', compact('dataBulanan', 'komoditas'));
    }

    // Daftar Menjadi Admin dari Menu Profil
    public function daftarAdmin(Request $request)
    {
        $request->validate([
            'nip' => 'required|string|max:30',
            'kode_aktivasi' => 'required|string'
        ]);

        if (strtoupper(trim($request->kode_aktivasi)) !== 'PALOPO2026') {
            return back()->with('error', 'Kode aktivasi admin salah. Hubungi Dinas Perdagangan Palopo (Kode demo: PALOPO2026).');
        }

        $user = Auth::user();
        $user->role = 'admin';
        $user->nip = $request->nip;
        $user->save();

        return back()->with('success', 'Selamat! Akun Anda sekarang resmi berstatus Admin SIPASEM.');
    }

    // Hapus Akun Permanen
    public function hapusAkun(Request $request)
    {
        $request->validate([
            'konfirmasi' => 'required|in:HAPUS'
        ], [
            'konfirmasi.in' => 'Ketik kata HAPUS dengan huruf kapital untuk menghapus akun.'
        ]);

        $user = Auth::user();
        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Akun Anda berhasil dihapus secara permanen.');
    }
}
