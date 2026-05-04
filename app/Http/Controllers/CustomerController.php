<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Hash;
use App\Helpers\ImageHelper; 


class CustomerController extends Controller
{
    // Redirect ke Google
    public function redirect()
    {
        return Socialite::driver('google')->redirect();
    }

    // Callback dari Google
    public function callback()
    {
        try {
            $socialUser = Socialite::driver('google')->user();

            // Cek apakah email sudah terdaftar
            $registeredUser = User::where('email', $socialUser->email)->first();

            if (!$registeredUser) {
                // Buat user baru
                $user = User::create([
                    'nama'     => $socialUser->name,
                    'email'    => $socialUser->email,
                    'role'     => '2', // Role customer
                    'status'   => 1,   // Status aktif
                    'password' => Hash::make('default_password'), // Password default (opsional)
                ]);

                // Buat data customer
                Customer::create([
                    'user_id'      => $user->id,
                    'google_id'    => $socialUser->id,
                    'google_token' => $socialUser->token,
                ]);

                // Login pengguna baru
                Auth::login($user);
            } else {
                // Jika email sudah terdaftar, langsung login
                Auth::login($registeredUser);
            }

            // Redirect ke halaman utama
            return redirect()->intended('beranda');

        } catch (\Exception $e) {
            // Jika terjadi error
            return redirect('/')->with('error', 'Terjadi kesalahan saat login dengan Google.');
        }
    }

    public function logout(Request $request)
    {
        Auth::logout(); // Logout pengguna

        $request->session()->invalidate(); // Hapus session
        $request->session()->regenerateToken(); // Regenerate CSRF token

        return redirect('/')->with('success', 'Anda telah berhasil logout.');
    }

    public function index()
    {
       $customer = Customer::orderBy('id', 'desc')->get();
       return view('backend.v_customer.index', [
           'judul' => 'Customer',
           'sub' => 'Halaman Customer',
           'index' => $customer
       ]);
    }

    public function akun($id)
{
    $loggedInCustomerId = Auth::user()->id;

    // Cek apakah ID yang diberikan sama dengan user yang login
    if ($id != $loggedInCustomerId) {
        return redirect()
            ->route('customer.akun', ['id' => $loggedInCustomerId])
            ->with('msgError', 'Anda tidak berhak mengakses akun ini.');
    }

    $customer = Customer::where('user_id', $id)->firstOrFail();

    return view('v_customer.edit', [
        'judul'    => 'Customer',
        'subJudul' => 'Akun Customer',
        'edit'     => $customer
    ]);
}


public function updateAkun(Request $request, $id)
{
    $customer = Customer::where('user_id', $id)->firstOrFail();

    $rules = [
        'nama' => 'required|max:255',
        'hp'   => 'required|min:10|max:13',
        'foto' => 'image|mimes:jpeg,jpg,png,gif|max:1024',
    ];

    $messages = [
        'foto.image' => 'Format gambar harus jpeg, jpg, png, atau gif.',
        'foto.max'   => 'Ukuran file maksimal 1024 KB.',
    ];

    // Validasi tambahan jika data berubah
    if ($request->email != $customer->user->email) {
        $rules['email'] = 'required|max:255|email|unique:users,email';
    }

    if ($request->alamat != $customer->alamat) {
        $rules['alamat'] = 'required';
    }

    if ($request->pos != $customer->pos) {
        $rules['pos'] = 'required';
    }

    $validatedData = $request->validate($rules, $messages);

    // Upload foto
    if ($request->file('foto')) {

        // Hapus foto lama
        if ($customer->user->foto) {
            $oldImagePath = public_path('storage/img-customer/' . $customer->user->foto);

            if (file_exists($oldImagePath)) {
                unlink($oldImagePath);
            }
        }

        $file = $request->file('foto');
        $extension = $file->getClientOriginalExtension();
        $fileName = date('YmdHis') . '_' . uniqid() . '.' . $extension;

        $directory = 'storage/img-customer/';

        // Upload + resize
        ImageHelper::uploadAndResize($file, $directory, $fileName, 385, 400);

        $validatedData['foto'] = $fileName;
    }

    // Update tabel user
    $customer->user->update($validatedData);

    // Update tabel customer
    $customer->update([
        'alamat' => $request->input('alamat'),
        'pos'    => $request->input('pos'),
    ]);

    return redirect()
        ->route('customer.akun', $id)
        ->with('success', 'Data berhasil diperbarui');
}
}