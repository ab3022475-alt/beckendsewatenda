<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GoogleLoginCodeNotification extends Notification
{
    public function __construct(public readonly string $code)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode verifikasi login Tendaku BWI')
            ->greeting('Verifikasi login Google')
            ->line('Masukkan kode berikut pada halaman verifikasi:')
            ->line($this->code)
            ->line('Kode berlaku selama 10 menit. Jangan bagikan kode ini kepada siapa pun.');
    }
}
