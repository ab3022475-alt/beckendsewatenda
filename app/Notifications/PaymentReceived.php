<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PaymentReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $notifiable->role === 'admin' ? ['database'] : ['database', 'mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Pembayaran diterima',
            'message' => 'Pembayaran untuk pesanan '.$this->bookingCode().' telah diterima.',
            'booking_id' => $this->booking->id,
            'booking_code' => $this->bookingCode(),
            'url' => $this->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pembayaran pesanan Anda telah diterima')
            ->greeting('Halo '.$notifiable->name)
            ->line('Pembayaran untuk pesanan '.$this->bookingCode().' telah diterima.')
            ->action('Lihat pesanan', $this->absoluteUrl())
            ->line('Terima kasih telah memilih Tendaku BWI.');
    }

    private function bookingCode(): string
    {
        return $this->booking->payment_gateway_order_id ?: 'TBWI-'.$this->booking->id;
    }

    private function url(): string
    {
        return '/orders?booking_id='.$this->booking->id;
    }

    private function absoluteUrl(): string
    {
        return rtrim((string) config('services.frontend_url'), '/').$this->url();
    }
}
