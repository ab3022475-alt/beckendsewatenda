<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

class ReturnReminder extends Notification
{
    public function __construct(
        private readonly Booking $booking,
        private readonly string $stage,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $code = $this->booking->payment_gateway_order_id ?: 'TBWI-'.$this->booking->id;
        $overdue = $this->stage === 'overdue';

        return [
            'title' => $overdue ? 'Pengembalian terlambat' : 'Pengingat pengembalian',
            'message' => $overdue
                ? 'Masa sewa pesanan '.$code.' telah berakhir. Mohon segera kembalikan perlengkapan.'
                : 'Masa sewa pesanan '.$code.' berakhir besok. Mohon siapkan pengembalian perlengkapan.',
            'booking_id' => $this->booking->id,
            'booking_code' => $code,
            'url' => '/orders?booking_id='.$this->booking->id,
            'reminder_stage' => $this->stage,
        ];
    }
}
