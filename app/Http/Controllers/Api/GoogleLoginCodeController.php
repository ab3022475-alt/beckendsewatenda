<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BrevoEmailService;
use App\Services\GoogleLoginCodeService;
use Illuminate\Http\Request;

class GoogleLoginCodeController extends Controller
{
    public function verify(Request $request, GoogleLoginCodeService $codes)
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'size:64'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        return response()->json(
            $codes->verify($validated['challenge'], $validated['code']),
        );
    }

    public function resend(
        Request $request,
        GoogleLoginCodeService $codes,
        BrevoEmailService $email,
    )
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'size:64'],
        ]);
        $delivery = $codes->resend($validated['challenge']);
        $email->sendGoogleLoginCode($delivery['user'], $delivery['code']);

        return response()->json([
            'message' => 'Kode verifikasi baru telah dikirim ke email Google Anda.',
        ]);
    }
}
