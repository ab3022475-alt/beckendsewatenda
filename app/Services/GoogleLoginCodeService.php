<?php

namespace App\Services;

use App\Models\GoogleLoginChallenge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class GoogleLoginCodeService
{
    private const CODE_LIFETIME_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    private const MAX_RESENDS = 3;

    private const RESEND_COOLDOWN_SECONDS = 60;

    public function create(User $user): array
    {
        GoogleLoginChallenge::where('expires_at', '<=', now())->delete();
        GoogleLoginChallenge::where('user_id', $user->id)->delete();

        $challenge = Str::random(64);
        $code = $this->generateCode();

        GoogleLoginChallenge::create([
            'user_id' => $user->id,
            'challenge_hash' => hash('sha256', $challenge),
            'code_hash' => $this->codeHash($code),
            'expires_at' => now()->addMinutes(self::CODE_LIFETIME_MINUTES),
            'last_sent_at' => now(),
        ]);

        return ['challenge' => $challenge, 'code' => $code];
    }

    public function verify(string $challengeToken, string $code): array
    {
        $result = DB::transaction(function () use ($challengeToken, $code) {
            $challenge = GoogleLoginChallenge::where(
                'challenge_hash',
                hash('sha256', $challengeToken),
            )->lockForUpdate()->first();

            if (! $challenge) {
                return ['error' => 'Kode verifikasi tidak valid atau sudah kedaluwarsa.'];
            }

            if ($challenge->expires_at->isPast()) {
                $challenge->delete();

                return ['error' => 'Kode verifikasi sudah kedaluwarsa. Silakan mulai login Google lagi.'];
            }

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->delete();

                return ['error' => 'Batas percobaan tercapai. Silakan mulai login Google lagi.'];
            }

            if (! hash_equals($challenge->code_hash, $this->codeHash($code))) {
                $challenge->attempts++;
                $attemptsExhausted = $challenge->attempts >= self::MAX_ATTEMPTS;
                if ($attemptsExhausted) {
                    $challenge->delete();
                } else {
                    $challenge->save();
                }

                return [
                    'error' => $attemptsExhausted
                        ? 'Batas percobaan tercapai. Silakan mulai login Google lagi.'
                        : 'Kode verifikasi salah.',
                ];
            }

            $user = $challenge->user;
            $challenge->delete();
            $user->loginEvents()->create([
                'provider' => 'google',
                'logged_in_at' => now(),
            ]);

            return [
                'token' => $user->createToken('web')->plainTextToken,
                'user' => $user,
            ];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages(['code' => $result['error']]);
        }

        return $result;
    }

    public function resend(string $challengeToken): array
    {
        $result = DB::transaction(function () use ($challengeToken) {
            $challenge = GoogleLoginChallenge::where(
                'challenge_hash',
                hash('sha256', $challengeToken),
            )->lockForUpdate()->first();

            if (! $challenge || $challenge->expires_at->isPast()) {
                if ($challenge) {
                    $challenge->delete();
                }

                return ['error' => 'Sesi verifikasi berakhir. Silakan mulai login Google lagi.'];
            }

            if ($challenge->attempts >= self::MAX_ATTEMPTS) {
                $challenge->delete();

                return ['error' => 'Batas percobaan tercapai. Silakan mulai login Google lagi.'];
            }

            if ($challenge->resends >= self::MAX_RESENDS) {
                return ['error' => 'Batas kirim ulang tercapai. Silakan mulai login Google lagi.'];
            }

            if ($challenge->last_sent_at->diffInSeconds(now()) < self::RESEND_COOLDOWN_SECONDS) {
                return ['error' => 'Tunggu 60 detik sebelum meminta kode baru.'];
            }

            $code = $this->generateCode();
            $challenge->code_hash = $this->codeHash($code);
            $challenge->expires_at = now()->addMinutes(self::CODE_LIFETIME_MINUTES);
            $challenge->last_sent_at = now();
            $challenge->resends++;
            $challenge->save();

            return ['user' => $challenge->user, 'code' => $code];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages(['challenge' => $result['error']]);
        }

        return $result;
    }

    private function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
