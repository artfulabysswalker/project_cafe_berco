<?php

namespace App\Http\Controllers;

use App\Models\PasswordResetRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetRequestController extends Controller
{
    /**
     * Show list of password reset requests
     */
    public function index()
    {
        $requests = PasswordResetRequest::with('user')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return view('admin.password-reset-requests.index', compact('requests'));
    }

    /**
     * Show form for creating reset request
     */
    public function create()
    {
        return view('auth.login');
    }

    /**
     * Store password reset request
     *
     * Mendukung dua jalur:
     *  - Tamu: username/email akun + alasan (POST /password/request)
     *  - Admin: id_user akun + alasan (POST /reset-request)
     *
     * Nama lengkap dan email selalu diambil dari akun yang valid, bukan dari
     * input klien, sehingga field NOT NULL di tabel tidak pernah kosong.
     */
    public function store(Request $request)
    {
        $request->validate([
            'id_user' => 'nullable|integer|exists:users,id_user',
            'username' => 'nullable|string|max:255',
            'email' => 'nullable|email|max:255',
            'reason' => 'required|string|max:1000',
        ], [
            'reason.required' => 'Alasan permintaan reset password wajib diisi.',
            'reason.max' => 'Alasan permintaan reset password terlalu panjang (maksimal 1000 karakter).',
            'id_user.exists' => 'Akun yang dipilih tidak ditemukan.',
        ]);

        $user = null;

        if ($request->filled('id_user')) {
            $user = User::where('id_user', (int) $request->input('id_user'))->first();
        } else {
            $identifier = $request->input('username') ?: $request->input('email');

            if ($identifier) {
                $user = User::where('username', $identifier)
                    ->orWhere('email', $identifier)
                    ->first();
            }
        }

        if (! $user && auth()->check()) {
            $user = auth()->user();
        }

        if (! $user) {
            return back()->with('error', 'Akun pengguna yang diminta tidak ditemukan.');
        }

        PasswordResetRequest::create([
            'id_user' => $user->id_user,
            'full_name' => $user->name,
            'email' => $user->email,
            'reason' => $request->input('reason'),
            'status' => 'pending',
        ]);

        return back()->with('success', 'Permintaan reset password telah dikirim ke administrator.');
    }

    /**
     * Reset user password through a one-time pending reset request.
     *
     * The request ID (not the user ID) identifies the ticket, so processing
     * one ticket never touches other tickets for the same account. The whole
     * operation runs in a transaction: if the password write succeeds but the
     * status update fails, the password change is rolled back.
     */
    public function resetDefault(Request $request, int $resetRequest)
    {
        try {
            $result = DB::transaction(function () use ($resetRequest) {
                $ticket = PasswordResetRequest::whereKey($resetRequest)->lockForUpdate()->first();

                if (! $ticket) {
                    return ['success' => false, 'message' => 'Request reset password tidak ditemukan.'];
                }

                if ($ticket->status !== 'pending') {
                    return ['success' => false, 'message' => 'Request reset password ini sudah diproses.'];
                }

                $user = $ticket->user;

                if (! $user) {
                    throw new \RuntimeException('Akun yang terhubung dengan permintaan reset tidak ditemukan.');
                }

                // Tidak ada password tetap: setiap reset menghasilkan password
                // acak kuat. Tiket ini adalah token sekali pakai; status
                // pending -> resolved hanya bisa terjadi satu kali karena
                // baris terkunci dan divalidasi di dalam transaksi.
                $temporaryPassword = Str::password(32);

                $user->password = Hash::make($temporaryPassword);
                $user->save();

                $ticket->status = 'resolved';
                $ticket->save();

                return [
                    'success' => true,
                    'message' => 'Password '.$user->name.' berhasil direset.',
                    'password' => $temporaryPassword,
                ];
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Gagal mereset password. Perubahan dibatalkan dan password tidak berubah.');
        }

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with(
            'success',
            $result['message'].' Password sementara: '.$result['password']
        );
    }
}
