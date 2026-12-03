<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Booking;
use App\Models\Tent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BookingController extends Controller
{
    public function index()
    {
        return response()->json(Booking::with(['user', 'tent'])->latest()->get());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'tent_id' => ['required', 'exists:tents,id'],
            'start_date' => ['required', 'date', 'after_or_equal:today'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'payment_proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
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
            $proofUrl = '/storage/'.$request->file('payment_proof')->store('payment-proofs', 'public');

            return Booking::create([
                'user_id' => $request->user()->id,
                'tent_id' => $tent->id,
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'total_price' => $days * $tent->price_per_day,
                'payment_proof_url' => $proofUrl,
                'status' => 'pending',
            ]);
        });

        return response()->json($booking->load(['tent', 'user']), 201);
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

        $booking->update($validated);
        return response()->json($booking->load(['tent', 'user']));
    }
}
