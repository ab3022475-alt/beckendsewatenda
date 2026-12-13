<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Tent;
use App\Models\User;
use App\Notifications\BookingCreated;
use App\Notifications\BookingStatusChanged;
use App\Notifications\PaymentReceived;
use App\Notifications\ReturnReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_creation_notifies_admin(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token',
            ], 201),
        ]);

        $customer = $this->createUser('customer');
        $admin = $this->createUser('admin');
        $tent = $this->createTent();

        $this->actingAs($customer, 'sanctum')
            ->postJson('/api/bookings', [
                'tent_id' => $tent->id,
                'start_date' => now()->addDays(2)->toDateString(),
                'end_date' => now()->addDays(3)->toDateString(),
            ])
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
            'type' => BookingCreated::class,
        ]);
    }

    public function test_repeated_midtrans_notification_does_not_duplicate_notifications(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);

        $customer = $this->createUser('customer');
        $admin = $this->createUser('admin');
        $booking = $this->createBooking($customer);
        $payload = $this->signedPayload($booking);

        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();
        $this->postJson('/api/payments/midtrans/notification', $payload)->assertOk();

        $this->assertSame(
            1,
            $customer->notifications()->where('type', PaymentReceived::class)->count(),
        );
        $this->assertSame(
            1,
            $admin->notifications()->where('type', PaymentReceived::class)->count(),
        );
        $this->assertSame(
            1,
            $customer->notifications()->where('type', BookingStatusChanged::class)->count(),
        );
    }

    public function test_user_cannot_list_or_mark_another_users_notification_as_read(): void
    {
        $owner = $this->createUser('customer');
        $otherUser = $this->createUser('customer');
        $notificationId = (string) Str::uuid();

        $owner->notifications()->create([
            'id' => $notificationId,
            'type' => BookingCreated::class,
            'data' => [
                'title' => 'Pesanan baru',
                'message' => 'Pesanan dibuat.',
                'booking_id' => 1,
                'booking_code' => 'TBWI-1-ABCDEFGH',
                'url' => '/orders?booking_id=1',
            ],
        ]);

        $this->actingAs($otherUser, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonMissingPath('data.0.id');

        $this->postJson('/api/notifications/'.$notificationId.'/read')
            ->assertNotFound();

        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'read_at' => null,
        ]);
    }

    public function test_return_reminders_are_sent_for_due_tomorrow_and_overdue_bookings_once(): void
    {
        $customer = $this->createUser('customer');
        $dueTomorrow = $this->createBooking($customer);
        $dueTomorrow->update([
            'status' => 'confirmed',
            'end_date' => now()->addDay()->toDateString(),
        ]);
        $overdue = $this->createBooking($customer);
        $overdue->update([
            'status' => 'confirmed',
            'end_date' => now()->subDay()->toDateString(),
        ]);

        $this->artisan('app:send-return-reminders')->assertSuccessful();
        $this->artisan('app:send-return-reminders')->assertSuccessful();

        $this->assertSame(
            2,
            $customer->notifications()->where('type', ReturnReminder::class)->count(),
        );
    }

    private function createUser(string $role): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Uji',
            'email' => $role.'-'.Str::random(8).'@example.test',
            'password' => bcrypt('password-aman'),
            'role' => $role,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function createTent(): Tent
    {
        return Tent::create([
            'name' => 'Tenda Uji',
            'capacity' => 2,
            'price_per_day' => 100000,
            'stock_total' => 2,
            'stock_available' => 2,
            'status' => 'available',
        ]);
    }

    private function createBooking(User $customer): Booking
    {
        $tent = $this->createTent();

        return Booking::create([
            'user_id' => $customer->id,
            'tent_id' => $tent->id,
            'start_date' => now()->addDays(2)->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
            'total_price' => 100000,
            'payment_gateway_order_id' => 'TBWI-'.Str::upper(Str::random(8)),
            'status' => 'pending',
        ]);
    }

    private function signedPayload(Booking $booking): array
    {
        $payload = [
            'order_id' => $booking->payment_gateway_order_id,
            'status_code' => '200',
            'gross_amount' => number_format((float) $booking->total_price, 2, '.', ''),
            'transaction_status' => 'settlement',
        ];
        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'SB-Mid-server-test-key',
        );

        return $payload;
    }
}
