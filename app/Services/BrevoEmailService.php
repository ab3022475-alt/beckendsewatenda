<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BrevoEmailService
{
    public function sendGoogleLoginCode(User $user, string $code): void
    {
        $apiKey = config('services.brevo.api_key');
        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('BREVO_API_KEY belum dikonfigurasi.');
        }

        $senderEmail = (string) config('mail.from.address');
        if ($senderEmail === '' || $senderEmail === 'hello@example.com') {
            throw new RuntimeException('MAIL_FROM_ADDRESS harus berupa sender terverifikasi di Brevo.');
        }

        Http::withHeaders(['api-key' => $apiKey])
            ->acceptJson()
            ->timeout(15)
            ->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => [
                    'name' => (string) config('mail.from.name'),
                    'email' => $senderEmail,
                ],
                'to' => [[
                    'email' => $user->email,
                    'name' => $user->name,
                ]],
                'subject' => 'Kode verifikasi login Tendaku BWI',
                'textContent' => "Halo {$user->name},\n\n"
                    ."Kode verifikasi login Google Anda: {$code}\n\n"
                    ."Kode berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.",
            ])
            ->throw();
    }
}
