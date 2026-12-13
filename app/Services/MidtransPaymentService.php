<?php

namespace App\Services;

use App\Mail\BookingStatusChanged;
use App\Models\Booking;
use App\Models\InventoryLog;
use App\Models\Tent;
use App\Models\User;
use App\Notifications\BookingStatusChanged as BookingStatusNotification;
use App\Notifications\PaymentReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class MidtransPaymentService
{
    public function createOrderId(int $bookingId): string
    {
        return 'TBWI-'.$bookingId.'-'.Str::upper(Str::random(8));
    }

    public function createTransaction(Booking $booking): array
    {
        $serverKey = $this->serverKey();

        $frontendUrl = rtrim(config('services.frontend_url'), '/');
        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post(config('services.midtrans.snap_api_url'), [
                'transaction_details' => [
                    'order_id' => $booking->payment_gateway_order_id,
                    'gross_amount' => (int) round((float) $booking->total_price),
                ],
                'item_details' => [[
                    'id' => (string) $booking->tent_id,
                    'price' => (int) round((float) $booking->total_price),
                    'quantity' => 1,
                    'name' => mb_substr($booking->tent->name, 0, 50),
                ]],
                'customer_details' => [
                    'first_name' => $booking->user->name,
                    'email' => $booking->user->email,
                ],
                // 'enabled_payments' => ['qris'], // <--- BARIS INI SUDAH DIHAPUS
                'callbacks' => [
                    'finish' => $frontendUrl.'/orders?booking_id='.$booking->id,
                ],
                'expiry' => [
                    'start_time' => now()->format('Y-m-d H:i:s O'),
                    'unit' => 'hour',
                    'duration' => 24,
                ],
            ]);

        if (! $response->successful()) {
            Log::error('Midtrans Snap transaction creation failed.', [
                'booking_id' => $booking->id,
                'http_status' => $response->status(),
            ]);
            throw new HttpException(502, 'Checkout QRIS tidak dapat dibuat. Silakan coba lagi.');
        }

        $transaction = $response->json();
        if (! is_array($transaction) || ! isset($transaction['redirect_url']) || ! is_string($transaction['redirect_url'])) {
            Log::error('Midtrans Snap returned an invalid transaction response.', ['booking_id' => $booking->id]);
            throw new HttpException(502, 'Respons checkout QRIS tidak valid. Silakan coba lagi.');
        }

        return $transaction;
    }

    public function processNotification(array $payload): Booking
    {
        $serverKey = $this->serverKey();

        foreach (['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status'] as $field) {
            if (! isset($payload[$field]) || ! is_string($payload[$field])) {
                throw new HttpException(400, 'Notifikasi pembayaran tidak lengkap.');
            }
        }

        $expectedSignature = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey
        );
        if (! hash_equals($expectedSignature, $payload['signature_key'])) {
            throw new HttpException(403, 'Tanda tangan notifikasi pembayaran tidak valid.');
        }

        $booking = Booking::where('payment_gateway_order_id', $payload['order_id'])->first();
        if (! $booking) {
            throw new HttpException(404, 'Pesanan pembayaran tidak ditemukan.');
        }
        if (number_format((float) $payload['gross_amount'], 2, '.', '') !== number_format((float) $booking->total_price, 2, '.', '')) {
            throw new HttpException(422, 'Nominal pembayaran tidak sesuai dengan pesanan.');
        }

        $transactionStatus = $payload['transaction_status'];
        $fraudStatus = $payload['fraud_status'] ?? null;
        $paid = $transactionStatus === 'settlement'
            || ($transactionStatus === 'capture' && $fraudStatus === 'accept');
        $failed = in_array($transactionStatus, ['deny', 'expire', 'cancel'], true);

        $result = DB::transaction(function () use ($booking, $payload, $paid, $failed) {
            $lockedBooking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedBooking->status;
            $paymentReceived = false;

            if ($paid && $previousStatus === 'pending') {
                $tent = Tent::whereKey($lockedBooking->tent_id)->lockForUpdate()->firstOrFail();
                $paymentReceived = $lockedBooking->payment_paid_at === null;
                if ($tent->stock_available > 0) {
                    $tent->decrement('stock_available');
                    $tent->update(['status' => $tent->stock_available > 0 ? 'available' : 'booked']);
                    InventoryLog::create([
                        'tent_id' => $tent->id,
                        'change_type' => 'out',
                        'quantity' => 1,
                        'booking_id' => $lockedBooking->id,
                    ]);
                    $lockedBooking->status = 'confirmed';
                } else {
                    $lockedBooking->status = 'rejected';
                    $lockedBooking->admin_note = 'Pembayaran diterima, tetapi stok perlu ditinjau admin. Hubungi pelanggan untuk tindak lanjut.';
                }
                $lockedBooking->payment_paid_at = now();
            } elseif ($failed && $previousStatus === 'pending') {
                $lockedBooking->status = 'rejected';
                $lockedBooking->admin_note = 'Pembayaran QRIS tidak berhasil atau kedaluwarsa.';
            }

            $lockedBooking->payment_gateway_status = $payload['transaction_status'];
            $lockedBooking->save();
            return [
                'booking' => $lockedBooking->load(['tent', 'user']),
                'status_changed' => $lockedBooking->status !== $previousStatus,
                'payment_received' => $paymentReceived,
            ];
        });

        $updated = $result['booking'];
        if ($result['payment_received']) {
            if ($updated->user) {
                $updated->user->notify(new PaymentReceived($updated));
            }
            Notification::send(
                User::where('role', 'admin')->get(),
                new PaymentReceived($updated),
            );
        }

        if ($result['status_changed'] && $updated->user) {
            $updated->user->notify(new BookingStatusNotification($updated));
            try {
                Mail::to($updated->user->email)->send(new BookingStatusChanged($updated));
            } catch (\Throwable $exception) {
                Log::error('Unable to email customer about Midtrans payment status.', [
                    'booking_id' => $updated->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return $updated;
    }

    public function cancelTransaction(Booking $booking): void
    {
        if (! $booking->payment_gateway_order_id) {
            return;
        }

        $serverKey = $this->serverKey();

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post(
                rtrim(config('services.midtrans.api_url'), '/').'/'.rawurlencode($booking->payment_gateway_order_id).'/cancel'
            );

        if (! $response->successful()) {
            throw new HttpException(422, 'Pembayaran tidak dapat dibatalkan. Periksa status pembayaran dan coba lagi.');
        }
    }

    private function serverKey(): string
    {
        $environment = config('services.midtrans.environment');
        if (! in_array($environment, ['sandbox', 'production'], true)) {
            throw new HttpException(503, 'Environment Midtrans tidak valid.');
        }

        $serverKey = config('services.midtrans.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            throw new HttpException(503, 'Pembayaran belum dikonfigurasi. Admin perlu mengisi MIDTRANS_SERVER_KEY.');
        }

        $isSandboxKey = str_starts_with($serverKey, 'SB-');
        if (($environment === 'production') === $isSandboxKey) {
            throw new HttpException(503, 'MIDTRANS_SERVER_KEY tidak sesuai dengan MIDTRANS_ENVIRONMENT.');
        }

        return $serverKey;
    }
}
