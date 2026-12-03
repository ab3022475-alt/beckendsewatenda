<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_checkout_creates_qris_snap_transaction(): void
    {
        config([
            'services.midtrans.server_key' => 'sandbox-server-key',
            'services.midtrans.snap_api_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
        ]);
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
            ], 201),
        ]);

        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => bcrypt('password-aman'),
            'role' => 'customer',
        ]);
        $tent = Tent::create([
            'name' => 'Tenda Uji',
            'capacity' => 2,
            'price_per_day' => 100000,
            'stock_total' => 2,
            'stock_available' => 2,
            'status' => 'available',
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/bookings', [
                'tent_id' => $tent->id,
                'start_date' => now()->addDays(2)->toDateString(),
                'end_date' => now()->addDays(3)->toDateString(),
            ])
            ->assertCreated()
            ->assertJsonPath('payment_url', 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token')
            ->assertJsonPath('booking.status', 'pending');

        $this->assertDatabaseHas('bookings', [
            'user_id' => $user->id,
            'tent_id' => $tent->id,
            'payment_gateway_status' => 'pending',
        ]);
        Http::assertSent(fn ($request) => $request['enabled_payments'] === ['qris']);
    }

    public function test_signed_settlement_confirms_booking_and_decrements_stock_once(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);
        Mail::fake();

        $user = User::create([
            'name' => 'Pelanggan Uji',
            'email' => 'pelanggan@example.test',
            'password' => bcrypt('password-aman'),
            'role' => 'customer',
        ]);
        $tent = Tent::create([
            'name' => 'Tenda Uji',
            'capacity' => 2,
            'price_per_day' => 100000,
            'stock_total' => 2,
            'stock_available' => 2,
            'status' => 'available',
        ]);
        $booking = Booking::create([
            'user_id' => $user->id,
            'tent_id' => $tent->id,
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'total_price' => 100000,
            'payment_gateway_order_id' => 'TBWI-1-ABCDEFGH',
            'status' => 'pending',
        ]);
        $payload = $this->signedPayload($booking, 'settlement');

        $this->postJson('/api/payments/midtrans/notification', $payload)
            ->assertOk()
            ->assertJsonPath('booking_id', $booking->id);
        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();

        $this->assertDatabaseHas('bookings', ['id' => $booking->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('tents', ['id' => $tent->id, 'stock_available' => 1]);
        $this->assertDatabaseCount('inventory_logs', 1);
    }

    public function test_invalid_midtrans_signature_is_rejected(): void
    {
        config(['services.midtrans.server_key' => 'sandbox-server-key']);

        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => 'TBWI-404-ABCDEFGH',
            'status_code' => '200',
            'gross_amount' => '100000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'invalid',
        ])->assertForbidden();
    }

    private function signedPayload(Booking $booking, string $status): array
    {
        $payload = [
            'order_id' => $booking->payment_gateway_order_id,
            'status_code' => '200',
            'gross_amount' => number_format((float) $booking->total_price, 2, '.', ''),
            'transaction_status' => $status,
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'sandbox-server-key'
        );

        return $payload;
    }
}
