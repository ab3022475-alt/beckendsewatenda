<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use App\Services\BrevoEmailService;
use App\Services\GoogleLoginCodeService;

class SocialAuthController extends Controller
{
    public function redirectToGoogle(): RedirectResponse
    {
        if (! $this->googleIsConfigured()) {
            return $this->frontendError('google_unconfigured');
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(
        GoogleLoginCodeService $codes,
        BrevoEmailService $email,
    ): RedirectResponse
    {
        if (! $this->googleIsConfigured()) {
            return $this->frontendError('google_unconfigured');
        }

        if (request()->query('error')) {
            request()->session()->forget('state');

            return $this->frontendError('google_cancelled');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException|GuzzleException $exception) {
            Log::warning('Google OAuth callback failed.', [
                'exception' => $exception::class,
            ]);

            return $this->frontendError('google_failed');
        }

        $email = $googleUser->getEmail();
        $providerUserId = $googleUser->getId();
        $verified = filter_var(
            data_get($googleUser->getRaw(), 'email_verified'),
            FILTER_VALIDATE_BOOLEAN,
        );

        if (! $email || ! $providerUserId || ! $verified) {
            return $this->frontendError('google_email_unverified');
        }

        $user = DB::transaction(function () use ($email, $providerUserId, $googleUser) {
            $account = SocialAccount::with('user')
                ->where('provider', 'google')
                ->where('provider_user_id', $providerUserId)
                ->first();

            $user = $account?->user;

            if (! $user) {
                $user = User::where('email', $email)->first();

                if (! $user) {
                    $name = $googleUser->getName()
                        ?: strstr($email, '@', true)
                        ?: $email;

                    $user = User::create([
                        'name' => $name,
                        'email' => $email,
                        'password' => null,
                        'role' => 'customer',
                    ]);
                }

                $user->socialAccounts()->firstOrCreate([
                    'provider' => 'google',
                    'provider_user_id' => $providerUserId,
                ]);
            }

            if (! $user->hasVerifiedEmail()) {
                if (strcasecmp($user->email, $email) !== 0) {
                    return null;
                }

                $user->markEmailAsVerified();
            }

            return $user;
        });

        if (! $user) {
            return $this->frontendError('google_email_unverified');
        }

        $verification = $codes->create($user);
        $email->sendGoogleLoginCode($user, $verification['code']);

        return redirect()->away(
            $this->frontendUrl().'/auth/callback#challenge='.rawurlencode($verification['challenge']),
        );
    }

    private function googleIsConfigured(): bool
    {
        return (bool) config('services.google.client_id')
            && (bool) config('services.google.client_secret')
            && (bool) config('services.google.redirect');
    }

    private function frontendError(string $error): RedirectResponse
    {
        return redirect()->away(
            $this->frontendUrl().'/auth/callback?error='.rawurlencode($error),
        );
    }

    private function frontendUrl(): string
    {
        return rtrim((string) config('services.frontend_url'), '/');
    }
}
