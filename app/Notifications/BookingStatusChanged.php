<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

class BookingStatusChanged extends Notification
{
    private const TITLES = [
        'confirmed' => 'Pesanan dikonfirmasi',
        'rejected' => 'Pesanan ditolak',
        'completed' => 'Pesanan selesai',
    ];

    public function __construct(private readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $code = $this->booking->payment_gateway_order_id ?: 'TBWI-'.$this->booking->id;
        $title = self::TITLES[$this->booking->status] ?? 'Status pesanan berubah';

        return [
            'title' => $title,
            'message' => 'Status pesanan '.$code.' sekarang '.$this->statusLabel().'.',
            'booking_id' => $this->booking->id,
            'booking_code' => $code,
            'url' => '/orders?booking_id='.$this->booking->id,
        ];
    }

    private function statusLabel(): string
    {
        return match ($this->booking->status) {
            'confirmed' => 'dikonfirmasi',
            'rejected' => 'ditolak',
            'completed' => 'selesai',
            default => 'berubah',
        };
    }
}
