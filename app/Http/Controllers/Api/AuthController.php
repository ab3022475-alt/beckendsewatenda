<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        return DB::transaction(function () use ($validated) {
            $user = User::create([
                ...$validated,
                'password' => Hash::make($validated['password']),
                'role' => 'customer',
            ]);

            // Buat OTP 6 digit
            $otp = (string) random_int(100000, 999999);
            $user->otp_code = $otp;
            $user->save();

            // Kirim OTP via API Brevo
            if (! $this->sendOtpEmail($user->email, $otp)) {
                throw ValidationException::withMessages([
                    'email' => 'Kode OTP gagal dikirim. Silakan coba lagi atau hubungi admin.',
                ]);
            }

            return response()->json([
                'message' => 'Akun berhasil dibuat. Silakan cek email untuk kode OTP.',
                'email' => $user->email,
            ], 201);
        });
    }

    public function verifyOtp(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'otp' => ['required', 'string', 'size:6'],
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || $user->otp_code !== $request->otp) {
            throw ValidationException::withMessages(['otp' => 'Kode OTP salah atau tidak valid.']);
        }

        $user->email_verified_at = now();
        $user->otp_code = null; // Hapus OTP setelah digunakan
        $user->save();

        return response()->json([
            'message' => 'Verifikasi berhasil. Silakan login.',
        ]);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();
        if (!$user || !$user->password || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email' => 'Email belum diverifikasi. Silakan verifikasi OTP terlebih dahulu.',
            ]);
        }

        abort_unless($request->hasSession(), 400, 'Autentikasi browser memerlukan sesi Sanctum.');

        DB::transaction(function () use ($user) {
            // Pastikan relasi loginEvents ada di model User
            $user->loginEvents()->create([
                'provider' => 'password',
                'logged_in_at' => now(),
            ]);
        });

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $user]);
    }

    public function resendVerification(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user && ! $user->hasVerifiedEmail()) {
            $otp = (string) random_int(100000, 999999);
            $user->otp_code = $otp;
            $user->save();
            if (! $this->sendOtpEmail($user->email, $otp)) {
                throw ValidationException::withMessages([
                    'email' => 'Kode OTP gagal dikirim. Silakan coba lagi atau hubungi admin.',
                ]);
            }
        }

        return response()->json([
            'message' => 'Jika email terdaftar dan belum diverifikasi, kode OTP baru akan dikirim.',
        ]);
    }

    public function logout(Request $request)
    {
        $accessToken = $request->user()->currentAccessToken();
        if ($accessToken instanceof \Laravel\Sanctum\PersonalAccessToken) {
            $accessToken->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Berhasil keluar']);
    }

    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email,'.$request->user()->id],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ]);

        $user = $request->user();
        $emailChanged = $user->email !== $validated['email'];
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        if ($emailChanged) {
            $otp = (string) random_int(100000, 999999);
            $user->otp_code = $otp;
            $user->save();
            if (! $this->sendOtpEmail($user->email, $otp)) {
                throw ValidationException::withMessages([
                    'email' => 'Alamat email diperbarui, tetapi kode OTP gagal dikirim. Silakan kirim ulang kode.',
                ]);
            }
        }

        return response()->json(['message' => 'Profil berhasil diperbarui. Cek email jika mengganti alamat email.', 'user' => $user]);
    }

    /**
     * Fungsi Helper untuk mengirim OTP via API Brevo (HTTPS)
     */
    private function sendOtpEmail($email, $otp)
    {
        $apiKey = config('services.brevo.api_key');
        $senderEmail = config('services.brevo.sender_email');
        $apiKey = is_string($apiKey) ? trim($apiKey) : '';
        $senderEmail = is_string($senderEmail) ? trim($senderEmail) : '';

        if ($apiKey === '' || $senderEmail === '') {
            Log::error('Brevo OTP email is not configured.', [
                'api_key_configured' => $apiKey !== '',
                'sender_email_configured' => $senderEmail !== '',
            ]);

            return false;
        }

        $response = Http::withHeaders([
            'api-key' => $apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ])->post('https://api.brevo.com/v3/smtp/email', [
            'sender' => [
                'name' => config('mail.from.name'),
                'email' => $senderEmail,
            ],
            'to' => [
                [
                    'email' => $email,
                    'name' => 'Pelanggan',
                ]
            ],
            'subject' => 'Kode OTP Verifikasi Akun',
            'htmlContent' => '<div style="font-family: Arial, sans-serif; padding: 20px;">
                                <h2>Verifikasi Akun Anda</h2>
                                <p>Gunakan kode OTP berikut untuk menyelesaikan proses verifikasi:</p>
                                <h1 style="color: #4F46E5; letter-spacing: 5px;">' . $otp . '</h1>
                                <p>Kode ini bersifat rahasia. Jangan bagikan kepada siapa pun.</p>
                              </div>',
        ]);

        if ($response->failed()) {
            Log::error('Brevo OTP email failed.', ['status' => $response->status()]);
            return false;
        }

        return true;
    }
}
