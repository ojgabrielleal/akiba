<?php

namespace App\Http\Controllers\Api\External\OAuthAccount;

use App\Http\Controllers\Controller;
use App\Models\OAuthAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

class OAuthAccountRedirectController extends Controller
{
    public function __invoke(Request $request, string $provider): RedirectResponse
    {
        abort_unless($this->isSupportedProvider($provider), 404);

        $redirect = $request->query('redirect');

        if (is_string($redirect) && str_starts_with($redirect, '/') && ! str_starts_with($redirect, '//')) {
            $request->session()->put('oauth_redirect_after_login', $redirect);
        } else {
            $request->session()->forget('oauth_redirect_after_login');
        }

        $isResync = $request->query('intent') === 'resync';
        $currentAccount = $request->attributes->get('oauth_account');

        if ($isResync && $currentAccount instanceof OAuthAccount && $currentAccount->provider === $provider) {
            $request->session()->put('oauth_resync_expected_provider_user_id', (string) $currentAccount->provider_user_id);
            $request->session()->put('oauth_resync_provider', $provider);
        } else {
            $request->session()->forget([
                'oauth_resync_expected_provider_user_id',
                'oauth_resync_provider',
            ]);
        }

        $driver = Socialite::driver($provider)->stateless();

        if ($isResync && $provider === 'google' && method_exists($driver, 'with')) {
            $driver = $driver->with(['prompt' => 'select_account']);
        }

        return $driver->redirect();
    }

    private function isSupportedProvider(string $provider): bool
    {
        return in_array($provider, ['discord', 'google'], true);
    }
}
