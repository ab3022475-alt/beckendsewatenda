<?php

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class BookingStatusChanged extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Booking $booking)
    {
    }

    public function build()
    {
        $statusLabels = [
            'pending' => 'Menunggu verifikasi',
            'confirmed' => 'Dikonfirmasi',
            'rejected' => 'Ditolak',
            'completed' => 'Selesai',
        ];

        return $this->subject('Status pesanan #'.$this->booking->id.' diperbarui')
            ->view('emails.booking-status', [
                'statusLabel' => $statusLabels[$this->booking->status] ?? $this->booking->status,
            ]);
    }
}
