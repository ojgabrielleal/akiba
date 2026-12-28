<?php

namespace App\Services;

use App\Models\OAuthAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Socialite\Contracts\User as ProviderUser;

class OAuthAccountService
{
    public function update(OAuthAccount $oauthAccount, array $data): OAuthAccount
    {
        return DB::transaction(function () use ($oauthAccount, $data) {
            $oauthAccount->update([
                'nickname' => $data['nickname'],
                'birth_date' => $data['birth_date'],
                'address' => $data['address'],
                'top_anime' => $data['top_anime'] ?? $oauthAccount->top_anime,
                'profile_completed_at' => now(),
            ]);

            return $oauthAccount;
        });
    }

    public function storeFromProvider(string $provider, ProviderUser $providerUser, Request $request): OAuthAccount
    {
        $oauth = DB::transaction(function () use ($provider, $providerUser) {
            $existing = OAuthAccount::query()
                ->where('provider', $provider)
                ->where('provider_user_id', $providerUser->getId())
                ->first();

            $attributes = [
                'username' => $this->username($provider, $providerUser),
                'email' => $providerUser->getEmail(),
                'avatar' => $providerUser->getAvatar(),
            ];

            if (! $existing || blank($existing->nickname)) {
                $attributes['nickname'] = $this->nickname($provider, $providerUser);
            }

            if ($existing) {
                $existing->update($attributes);

                return $existing->fresh();
            }

            return OAuthAccount::query()->create([
                'provider' => $provider,
                'provider_user_id' => $providerUser->getId(),
                ...$attributes,
            ]);
        });

        $this->revokeCurrentAccountToken($request);

        $plainTextToken = $oauth->createToken(
            'public-oauth-remember',
            ['public'],
            now()->addDays(30),
        )->plainTextToken;

        $this->queueAccountTokenCookie($plainTextToken, $request);

        return $oauth;
    }

    private function revokeCurrentAccountToken(Request $request): void
    {
        $currentToken = (string) $request->cookie('akiba_oauth_token');

        if ($currentToken === '') {
            return;
        }

        $accessToken = PersonalAccessToken::findToken($currentToken);

        if ($accessToken?->tokenable instanceof OAuthAccount) {
            $accessToken->delete();
        }
    }

    private function username(string $provider, ProviderUser $providerUser): ?string
    {
        return match ($provider) {
            'google' => $providerUser->getEmail(),
            default => $providerUser->getNickname(),
        };
    }

    private function nickname(string $provider, ProviderUser $providerUser): ?string
    {
        return match ($provider) {
            'google' => $providerUser->getName() ?? $providerUser->getNickname() ?? $providerUser->getEmail(),
            default => $providerUser->getName() ?? $providerUser->getNickname(),
        };
    }

    private function queueAccountTokenCookie(string $accountToken, Request $request): void
    {
        Cookie::queue(
            Cookie::make(
                'akiba_oauth_token',
                $accountToken,
                60 * 24 * 30,
                null,
                null,
                $request->isSecure(),
                true,
                false,
                'lax',
            )
        );
    }
}
