<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BookingCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $notifiable->role === 'admin' ? ['database'] : ['mail'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => 'Pesanan baru',
            'message' => 'Pesanan '.$this->bookingCode().' telah dibuat dan menunggu pembayaran.',
            'booking_id' => $this->booking->id,
            'booking_code' => $this->bookingCode(),
            'url' => $this->url(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Pesanan sewa Anda berhasil dibuat')
            ->greeting('Halo '.$notifiable->name)
            ->line('Pesanan '.$this->bookingCode().' berhasil dibuat dan menunggu pembayaran.')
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
