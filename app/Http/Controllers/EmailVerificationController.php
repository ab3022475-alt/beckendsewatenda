<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            return $this->redirectToFrontend('verification=invalid');
        }

        $user = User::findOrFail($id);
        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return $this->redirectToFrontend('verified=1');
    }

    private function redirectToFrontend(string $query): RedirectResponse
    {
        return redirect()->away(
            rtrim((string) config('services.frontend_url'), '/').'/login?'.$query,
        );
    }
}
