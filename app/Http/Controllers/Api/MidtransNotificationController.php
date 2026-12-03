<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MidtransPaymentService;
use Illuminate\Http\Request;

class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransPaymentService $payments)
    {
        $booking = $payments->processNotification($request->all());

        return response()->json([
            'message' => 'Notifikasi pembayaran diproses.',
            'booking_id' => $booking->id,
        ]);
    }
}
