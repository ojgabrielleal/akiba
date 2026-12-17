<?php

namespace App\Http\Controllers\Api\External\OAuthAccount;

use App\Http\Controllers\Controller;
use App\Services\OAuthAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class OAuthAccountCallbackController extends Controller
{
    public function __invoke(Request $request, OAuthAccountService $service, string $provider): RedirectResponse
    {
        abort_unless($this->isSupportedProvider($provider), 404);

        $redirect = $request->session()->pull('oauth_redirect_after_login', route('home', absolute: false));
        $expectedProviderUserId = $request->session()->pull('oauth_resync_expected_provider_user_id');
        $expectedProvider = $request->session()->pull('oauth_resync_provider');
        $isResync = is_string($expectedProviderUserId) && $expectedProvider === $provider;

        try {
            $providerUser = Socialite::driver($provider)->stateless()->user();

            if ($isResync && (string) $providerUser->getId() !== $expectedProviderUserId) {
                $providerLabel = $provider === 'discord' ? 'Discord' : 'Google';

                return redirect($redirect)->with('flash', [
                    'id' => uniqid('flash_', true),
                    'type' => 'error',
                    'icon' => '❌',
                    'message' => "A conta selecionada no {$providerLabel} não corresponde à conta conectada.",
                ]);
            }

            $service->storeFromProvider($provider, $providerUser, $request);
        } catch (Throwable $exception) {
            Log::warning('OAuth callback failed', [
                'provider' => $provider,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return redirect($redirect)->with('flash', [
                'id' => uniqid('flash_', true),
                'type' => 'error',
                'icon' => '❌',
                'message' => 'Não foi possível concluir o login. Tente novamente em instantes.',
            ]);
        }

        if ($isResync) {
            return redirect($redirect)->with('flash', [
                'id' => uniqid('flash_', true),
                'type' => 'success',
                'icon' => '✅',
                'message' => 'Conta ressincronizada com sucesso.',
            ]);
        }

        return redirect($redirect);
    }

    private function isSupportedProvider(string $provider): bool
    {
        return in_array($provider, ['discord', 'google'], true);
    }
}
