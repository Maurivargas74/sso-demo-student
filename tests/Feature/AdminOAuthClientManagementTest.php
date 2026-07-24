<?php

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\AuthCode;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\DeviceCode;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

uses(RefreshDatabase::class);

it('creates an oauth client and shows the id and secret once', function () {
    [$admin, $team] = makeAdminUser(['oauth.clients.create', 'oauth.clients.view']);

    $response = $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->post('/admin/oauth-clients', [
            'name' => 'Demo Application',
            'redirect_uris' => "https://app.example.com/callback\nhttps://admin.example.com/oauth/callback",
            'system_prefix' => 'demo',
        ]);

    $client = Client::query()->firstOrFail();

    $response
        ->assertRedirect(route('admin.oauth-clients.created', $client))
        ->assertSessionHas('oauth_client_secret');

    expect($client->name)->toBe('Demo Application')
        ->and($client->redirect_uris)->toBe([
            'https://app.example.com/callback',
            'https://admin.example.com/oauth/callback',
        ])
        ->and($client->grant_types)->toBe(['authorization_code', 'refresh_token'])
        ->and($client->confidential())->toBeTrue();

    $this->actingAs($admin)
        ->withSession([
            'current_team_id' => $team->id,
            'oauth_client_secret' => $response->baseResponse->getSession()->get('oauth_client_secret'),
        ])
        ->get(route('admin.oauth-clients.created', $client))
        ->assertSuccessful()
        ->assertSee('Client ID')
        ->assertSee($client->id)
        ->assertSee('Client Secret')
        ->assertSee('Back to list');
});

it('regenerates an oauth client secret and shows it once', function () {
    [$admin, $team] = makeAdminUser(['oauth.clients.edit', 'oauth.clients.view']);

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Application',
        ['https://app.example.com/callback']
    );

    $originalSecret = $client->secret;

    $response = $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->post(route('admin.oauth-clients.regenerate-secret', $client));

    $client->refresh();

    $response
        ->assertRedirect(route('admin.oauth-clients.regenerated', $client))
        ->assertSessionHas('oauth_client_secret');

    expect($client->secret)->not->toBe($originalSecret);

    $this->actingAs($admin)
        ->withSession([
            'current_team_id' => $team->id,
            'oauth_client_secret' => $response->baseResponse->getSession()->get('oauth_client_secret'),
        ])
        ->get(route('admin.oauth-clients.regenerated', $client))
        ->assertSuccessful()
        ->assertSee('Client Secret')
        ->assertSee('Back to list');
});

it('prevents unauthorized users from regenerating an oauth client secret', function () {
    [$admin, $team] = makeAdminUser(['oauth.clients.view']);

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Application',
        ['https://app.example.com/callback']
    );

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->post(route('admin.oauth-clients.regenerate-secret', $client))
        ->assertForbidden();
});

it('only updates the oauth client name and callback urls', function () {
    [$admin, $team] = makeAdminUser(['oauth.clients.edit', 'oauth.clients.view']);

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Old Application',
        ['https://old.example.com/callback']
    );

    $this->actingAs($admin)
        ->withSession(['current_team_id' => $team->id])
        ->get(route('admin.oauth-clients.edit', $client))
        ->assertSuccessful()
        ->assertSee('Allowed Callback URLs')
        ->assertDontSee('Revoked');

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->put(route('admin.oauth-clients.update', $client), [
            'name' => 'Updated Application',
            'redirect_uris' => 'https://new.example.com/callback',
            'grant_types' => ['client_credentials'],
            'revoked' => true,
            'system_prefix' => 'demo',
        ])
        ->assertRedirect(route('admin.oauth-clients.index'));

    $client->refresh();

    expect($client->name)->toBe('Updated Application')
        ->and($client->redirect_uris)->toBe(['https://new.example.com/callback'])
        ->and($client->grant_types)->toBe(['authorization_code', 'refresh_token'])
        ->and($client->revoked)->toBeFalse();
});

it('deletes an oauth client and its associated tokens', function () {
    [$admin, $team] = makeAdminUser(['oauth.clients.delete', 'oauth.clients.view']);

    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient(
        'Application To Delete',
        ['https://app.example.com/callback']
    );

    $token = Token::query()->create([
        'id' => str()->random(80),
        'user_id' => $admin->id,
        'client_id' => $client->id,
        'revoked' => false,
        'expires_at' => now()->addDay(),
    ]);

    RefreshToken::query()->create([
        'id' => str()->random(80),
        'access_token_id' => $token->id,
        'revoked' => false,
        'expires_at' => now()->addDays(30),
    ]);

    AuthCode::query()->create([
        'id' => str()->random(80),
        'user_id' => $admin->id,
        'client_id' => $client->id,
        'revoked' => false,
        'expires_at' => now()->addMinutes(10),
    ]);

    DeviceCode::query()->create([
        'id' => str()->random(80),
        'user_code' => str()->upper(str()->random(8)),
        'client_id' => $client->id,
        'scopes' => [],
        'revoked' => false,
        'expires_at' => now()->addMinutes(10),
    ]);

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->delete(route('admin.oauth-clients.destroy', $client))
        ->assertRedirect(route('admin.oauth-clients.index'));

    expect(Client::query()->find($client->id))->toBeNull()
        ->and(Token::query()->find($token->id))->toBeNull()
        ->and(RefreshToken::query()->where('access_token_id', $token->id)->exists())->toBeFalse()
        ->and(AuthCode::query()->where('client_id', $client->id)->exists())->toBeFalse()
        ->and(DeviceCode::query()->where('client_id', $client->id)->exists())->toBeFalse();
});
