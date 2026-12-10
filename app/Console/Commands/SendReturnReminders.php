<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\ReturnReminder;
use Illuminate\Console\Command;

class SendReturnReminders extends Command
{
    protected $signature = 'app:send-return-reminders';

    protected $description = 'Kirim pengingat pengembalian perlengkapan sewa.';

    public function handle(): int
    {
        $today = now()->startOfDay();
        $tomorrow = $today->copy()->addDay()->toDateString();

        Booking::with('user')
            ->where('status', 'confirmed')
            ->whereDate('end_date', $tomorrow)
            ->chunkById(100, fn ($bookings) => $bookings->each(
                fn (Booking $booking) => $this->sendOnce($booking, 'due_soon')
            ));

        Booking::with('user')
            ->where('status', 'confirmed')
            ->whereDate('end_date', '<', $today->toDateString())
            ->chunkById(100, fn ($bookings) => $bookings->each(
                fn (Booking $booking) => $this->sendOnce($booking, 'overdue')
            ));

        return self::SUCCESS;
    }

    private function sendOnce(Booking $booking, string $stage): void
    {
        $user = $booking->user;
        if (! $user || $user->role !== 'customer') {
            return;
        }

        $alreadySent = $user->notifications()
            ->where('type', ReturnReminder::class)
            ->get(['data'])
            ->contains(fn ($notification) => (int) ($notification->data['booking_id'] ?? 0) === $booking->id
                && ($notification->data['reminder_stage'] ?? null) === $stage);

        if (! $alreadySent) {
            $user->notify(new ReturnReminder($booking, $stage));
        }
    }
}
