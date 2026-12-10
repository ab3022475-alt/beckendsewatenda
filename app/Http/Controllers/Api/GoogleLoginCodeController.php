<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BrevoEmailService;
use App\Services\GoogleLoginCodeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class GoogleLoginCodeController extends Controller
{
    public function verify(Request $request, GoogleLoginCodeService $codes)
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'size:64'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        abort_unless($request->hasSession(), 400, 'Autentikasi browser memerlukan sesi Sanctum.');
        $result = $codes->verify($validated['challenge'], $validated['code']);
        Auth::guard('web')->login($result['user']);
        $request->session()->regenerate();

        return response()->json(['user' => $result['user']]);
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
