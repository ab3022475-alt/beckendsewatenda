<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Tent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Mail;
use App\Mail\BookingStatusChanged;
use App\Notifications\BookingCreated;
use App\Notifications\BookingStatusChanged as BookingStatusNotification;
use App\Services\MidtransPaymentService;
use Illuminate\Support\Facades\Notification;
use Throwable;

class BookingController extends Controller
{
    public function index()
    {
        return response()->json(Booking::with(['user', 'tent'])->latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, MidtransPaymentService $payments)
    {
        $validated = $request->validate([
            'tent_id' => ['required', 'exists:tents,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after:start_date'],
        ]);

        $booking = DB::transaction(function () use ($request, $validated) {
            $tent = Tent::whereKey($validated['tent_id'])->lockForUpdate()->firstOrFail();

            $overlapCount = Booking::where('tent_id', $tent->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->where('start_date', '<=', $validated['end_date'])
                ->where('end_date', '>=', $validated['start_date'])
                ->count();

            if ($overlapCount >= $tent->stock_total) {
                abort(422, 'Tenda tidak tersedia pada rentang tanggal tersebut.');
            }

            $days = now()->parse($validated['start_date'])->diffInDays(now()->parse($validated['end_date']));
            $days = max(1, $days);

            return Booking::create([
                'user_id' => $request->user()->id,
                'tent_id' => $tent->id,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'total_price' => $days * $tent->price_per_day,
                'status' => 'pending',
            ]);
        });

        $booking->payment_gateway_order_id = $payments->createOrderId($booking->id);
        $booking->save();
        $booking->load(['tent', 'user']);

        try {
            $transaction = $payments->createTransaction($booking);
        } catch (Throwable $exception) {
            $booking->delete();
            throw $exception;
        }

        $booking->payment_url = $transaction['redirect_url'];
        $booking->payment_gateway_status = 'pending';
        $booking->save();
        $booking->user->notify(new BookingCreated($booking));
        Notification::send(
            User::where('role', 'admin')->get(),
            new BookingCreated($booking),
        );

        return response()->json([
            'booking' => $booking->fresh(['tent', 'user']),
            'payment_url' => $booking->payment_url,
        ], 201);
    }
    
    public function myBookings(Request $request)
    {
        return response()->json(
            Booking::with('tent')->where('user_id', $request->user()->id)->latest()->get()
        );
    }
    
    public function updateStatus(Request $request, Booking $booking)
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'rejected', 'completed'])],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        [$booking, $statusChanged] = DB::transaction(function () use ($booking, $validated) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $tent = Tent::whereKey($booking->tent_id)->lockForUpdate()->firstOrFail();
            $previousStatus = $booking->status;
            $newStatus = $validated['status'];

            if ($previousStatus !== 'confirmed' && $newStatus === 'confirmed') {
                if ($tent->stock_available < 1) {
                    abort(422, 'Stok tenda tidak cukup untuk dikonfirmasi.');
                }
                $tent->decrement('stock_available');
                $tent->update(['status' => $tent->stock_available > 0 ? 'available' : 'booked']);
                $this->writeInventoryLog($tent, 'out', 1, $booking);
            } elseif ($previousStatus === 'confirmed' && in_array($newStatus, ['rejected', 'completed'], true)) {
                $tent->increment('stock_available');
                $tent->update(['status' => 'available']);
                $this->writeInventoryLog($tent, 'in', 1, $booking);
            }

            $booking->update($validated);
            return [
                $booking->load(['tent', 'user']),
                $previousStatus !== $newStatus,
            ];
        });

        if ($statusChanged && $booking->user) {
            $booking->user->notify(new BookingStatusNotification($booking));
        }
        if ($booking->user) {
            Mail::to($booking->user->email)->send(new BookingStatusChanged($booking));
        }

        return response()->json($booking);
    }

    public function cancel(Request $request, Booking $booking, MidtransPaymentService $payments)
    {
        if ($booking->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak memiliki akses ke pesanan ini.');
        }
        if ($booking->status !== 'pending') {
            abort(422, 'Pesanan yang sudah diproses tidak dapat dibatalkan.');
        }

        $payments->cancelTransaction($booking);
        $booking->update([
            'status' => 'rejected',
            'admin_note' => 'Dibatalkan oleh pelanggan.',
        ]);

        $booking->load(['tent', 'user']);
        if ($booking->user) {
            $booking->user->notify(new BookingStatusNotification($booking));
            Mail::to($booking->user->email)->send(new BookingStatusChanged($booking));
        }

        return response()->json($booking);
    }

    private function writeInventoryLog(Tent $tent, string $changeType, int $quantity, Booking $booking): void
    {
        if (! class_exists(\App\Models\InventoryLog::class)) {
            return;
        }
        $booking->tent()->associate($tent);
        \App\Models\InventoryLog::create([
            'tent_id' => $tent->id,
            'change_type' => $changeType,
            'quantity' => $quantity,
            'booking_id' => $booking->id,
        ]);
    }
}
