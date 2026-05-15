<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

class SocialAuthController extends Controller
{
    private const ALLOWED_PROVIDERS = ['google', 'facebook', 'apple'];

    private function assertProvider(string $provider): void
    {
        if (!in_array($provider, self::ALLOWED_PROVIDERS, true)) {
            abort(404);
        }
    }

    // Redirect to Provider
    public function redirectToProvider($provider)
    {
        $this->assertProvider((string) $provider);

        $driver = Socialite::driver($provider)->stateless();

        // Allow starting the flow with `?mode=json` (useful for mobile/SPA).
        // Important: do NOT modify redirect_uri (Google requires an exact match).
        // We carry the mode using the `state` param instead.
        if ((string) request()->query('mode', '') === 'json') {
            $driver = $driver->with([
                'state' => 'mode=json',
            ]);
        }

        return $driver->redirect();
    }

    // Callback from Provider
    public function handleProviderCallback($provider)
    {
        $this->assertProvider((string) $provider);

        try {
            $socialUser = Socialite::driver($provider)->stateless()->user();

            // Find or Create User
            $user = User::updateOrCreate(
                ['email' => $socialUser->getEmail()],
                [
                    'name'              => $socialUser->getName(),
                    'provider'          => $provider,
                    'provider_id'       => $socialUser->getId(),
                    'email_verified_at' => now(),
                ]
            );

            // Create Token
            $token = $user->createToken('social-login')->plainTextToken;

            // For mobile/SPA clients: return JSON instead of redirect.
            $mode = (string) request()->query('mode', '');
            $state = (string) request()->input('state', '');
            $isJsonMode = $mode === 'json' || str_contains($state, 'mode=json');

            if ($isJsonMode || request()->expectsJson()) {
                return response()->json([
                    'message' => 'Logged in successfully',
                    'user'    => $user,
                    'token'   => $token,
                ]);
            }

            // Default: redirect back to frontend with token in query string.
            $frontend = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/');
            return redirect()->to($frontend . '/auth/callback?token=' . $token);

        } catch (\Exception $e) {
            $frontend = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/');

            if (request()->expectsJson()) {
                return response()->json([
                    'message' => 'Social login failed',
                ], 400);
            }

            return redirect()->to($frontend . '/login?error=social_failed');
        }
    }
}
