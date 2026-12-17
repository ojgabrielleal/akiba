<?php

namespace Tests\Feature\Public;

use App\Models\OAuthAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as ProviderUser;
use Mockery;
use Tests\TestCase;

class OAuthAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_oauth_redirect_uses_socialite_provider(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')
            ->once()
            ->andReturnSelf();
        $provider->shouldReceive('redirect')
            ->once()
            ->andReturn(redirect()->away('https://discord.com/oauth2/authorize'));

        $socialite = Mockery::mock(SocialiteFactory::class);
        $socialite->shouldReceive('driver')
            ->once()
            ->with('discord')
            ->andReturn($provider);

        $this->app->instance(SocialiteFactory::class, $socialite);

        $this
            ->get('/oauth/discord/redirect')
            ->assertRedirect('https://discord.com/oauth2/authorize');
    }

    public function test_oauth_redirect_rejects_unsupported_provider(): void
    {
        $this
            ->get('/oauth/github/redirect')
            ->assertNotFound();
    }

    public function test_oauth_callback_stores_provider_account(): void
    {
        $providerUser = Mockery::mock(ProviderUser::class);
        $providerUser->shouldReceive('getId')->andReturn('discord-123');
        $providerUser->shouldReceive('getNickname')->andReturn('akiba_user');
        $providerUser->shouldReceive('getName')->andReturn('Akiba User');
        $providerUser->shouldReceive('getAvatar')->andReturn('https://cdn.example/avatar.webp');

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')
            ->once()
            ->andReturnSelf();
        $provider->shouldReceive('user')
            ->once()
            ->andReturn($providerUser);

        $socialite = Mockery::mock(SocialiteFactory::class);
        $socialite->shouldReceive('driver')
            ->once()
            ->with('discord')
            ->andReturn($provider);

        $this->app->instance(SocialiteFactory::class, $socialite);

        $this
            ->get('/oauth/discord/callback')
            ->assertRedirect(route('home'))
            ->assertCookie('akiba_oauth_token');

        $this->assertDatabaseHas('oauth_accounts', [
            'provider' => 'discord',
            'provider_user_id' => 'discord-123',
            'username' => 'akiba_user',
            'nickname' => 'Akiba User',
            'avatar' => 'https://cdn.example/avatar.webp',
        ]);

        $account = OAuthAccount::query()->firstOrFail();

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => $account->getMorphClass(),
            'tokenable_id' => $account->getKey(),
            'name' => 'public-oauth-remember',
        ]);
    }

    public function test_oauth_account_can_update_profile_without_internal_auth_session(): void
    {
        $account = OAuthAccount::query()->create([
            'provider' => 'discord',
            'provider_user_id' => 'discord-profile-1',
            'username' => 'akiba_listener',
            'nickname' => 'Ouvinte',
        ]);

        $token = $account->createToken('public-oauth-remember', ['public'], now()->addDays(30))->plainTextToken;

        $this
            ->withCookie('akiba_oauth_token', $token)
            ->patch('/profile', [
                'nickname' => 'Apelido Custom',
                'birth_date' => '1998-05-10',
                'address' => 'Salto - SP',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('oauth_accounts', [
            'id' => $account->id,
            'nickname' => 'Apelido Custom',
            'address' => 'Salto - SP',
        ]);

        $this->assertNotNull($account->fresh()->profile_completed_at);
    }

    public function test_oauth_resync_preserves_custom_nickname_and_revokes_previous_token(): void
    {
        $account = OAuthAccount::query()->create([
            'provider' => 'discord',
            'provider_user_id' => 'discord-resync-1',
            'username' => 'old_username',
            'nickname' => 'Meu Apelido',
            'avatar' => 'https://cdn.example/old.webp',
        ]);

        $oldToken = $account->createToken('public-oauth-remember', ['public'], now()->addDays(30));

        $providerUser = Mockery::mock(ProviderUser::class);
        $providerUser->shouldReceive('getId')->andReturn('discord-resync-1');
        $providerUser->shouldReceive('getNickname')->andReturn('new_username');
        $providerUser->shouldReceive('getName')->andReturn('Nome do Discord');
        $providerUser->shouldReceive('getAvatar')->andReturn('https://cdn.example/new.webp');

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('user')->once()->andReturn($providerUser);

        $socialite = Mockery::mock(SocialiteFactory::class);
        $socialite->shouldReceive('driver')->once()->with('discord')->andReturn($provider);

        $this->app->instance(SocialiteFactory::class, $socialite);

        $this
            ->withCookie('akiba_oauth_token', $oldToken->plainTextToken)
            ->withSession([
                'oauth_redirect_after_login' => '/radio',
                'oauth_resync_expected_provider_user_id' => 'discord-resync-1',
                'oauth_resync_provider' => 'discord',
            ])
            ->get('/oauth/discord/callback')
            ->assertRedirect('/radio')
            ->assertCookie('akiba_oauth_token');

        $this->assertDatabaseHas('oauth_accounts', [
            'id' => $account->id,
            'username' => 'new_username',
            'nickname' => 'Meu Apelido',
            'avatar' => 'https://cdn.example/new.webp',
        ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $oldToken->accessToken->id,
        ]);

        $this->assertSame(1, $account->tokens()->count());
    }

    public function test_oauth_resync_rejects_mismatched_provider_account(): void
    {
        $account = OAuthAccount::query()->create([
            'provider' => 'google',
            'provider_user_id' => 'google-original-1',
            'username' => 'original@example.com',
            'nickname' => 'Conta Original',
        ]);

        $token = $account->createToken('public-oauth-remember', ['public'], now()->addDays(30))->plainTextToken;

        $providerUser = Mockery::mock(ProviderUser::class);
        $providerUser->shouldReceive('getId')->andReturn('google-other-2');

        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('user')->once()->andReturn($providerUser);

        $socialite = Mockery::mock(SocialiteFactory::class);
        $socialite->shouldReceive('driver')->once()->with('google')->andReturn($provider);

        $this->app->instance(SocialiteFactory::class, $socialite);

        $this
            ->withCookie('akiba_oauth_token', $token)
            ->withSession([
                'oauth_redirect_after_login' => '/radio',
                'oauth_resync_expected_provider_user_id' => 'google-original-1',
                'oauth_resync_provider' => 'google',
            ])
            ->get('/oauth/google/callback')
            ->assertRedirect('/radio')
            ->assertSessionHas('flash.type', 'error');

        $this->assertDatabaseMissing('oauth_accounts', [
            'provider' => 'google',
            'provider_user_id' => 'google-other-2',
        ]);
    }

    public function test_oauth_redirect_clears_stale_redirect_when_not_provided(): void
    {
        $provider = Mockery::mock(Provider::class);
        $provider->shouldReceive('stateless')->once()->andReturnSelf();
        $provider->shouldReceive('redirect')->once()->andReturn(redirect()->away('https://discord.com/oauth2/authorize'));

        $socialite = Mockery::mock(SocialiteFactory::class);
        $socialite->shouldReceive('driver')->once()->with('discord')->andReturn($provider);

        $this->app->instance(SocialiteFactory::class, $socialite);

        $this
            ->withSession(['oauth_redirect_after_login' => '/old-page'])
            ->get('/oauth/discord/redirect')
            ->assertRedirect('https://discord.com/oauth2/authorize')
            ->assertSessionMissing('oauth_redirect_after_login');
    }
}
