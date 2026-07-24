<?php

namespace App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\DeviceCode;
use Laravel\Passport\RefreshToken;

class OAuthClientService
{
    public function __construct(
        private readonly ClientRepository $clients
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], string $search = ''): LengthAwarePaginator
    {
        return Client::query()
            ->where('revoked', false)
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(15);
    }

    public function findOrFail(int|string $id): Client
    {
        return Client::findOrFail($id);
    }

    /** @return array<string, mixed> */
    public function formState(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Client
    {
        $client = $this->clients->createAuthorizationCodeGrantClient(
            $data['name'],
            $this->redirectUrisFrom($data['redirect_uris'])
        );

        $this->updateExtraFields($client, $data);

        return $client;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Client $client, array $data): void
    {
        $this->clients->update(
            $client,
            $data['name'],
            $this->redirectUrisFrom($data['redirect_uris'])
        );

        $this->updateExtraFields($client, $data);
    }

    public function delete(Client $client): void
    {
        DB::transaction(function () use ($client): void {
            $tokenIds = $client->tokens()->pluck('id');

            RefreshToken::query()
                ->whereIn('access_token_id', $tokenIds)
                ->delete();

            $client->tokens()->delete();

            $client->authCodes()->delete();

            DeviceCode::query()
                ->where('client_id', $client->id)
                ->delete();

            $client->delete();
        });
    }

    public function regenerateSecret(Client $client): Client
    {
        $this->clients->regenerateSecret($client);

        if (! empty($client->webhook_url)) {
            $client->update(['webhook_secret' => $client->plain_secret]);
        }

        return $client;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function updateExtraFields(Client $client, array $data): void
    {
        $attributes = [];

        if (array_key_exists('system_prefix', $data)) {
            $attributes['system_prefix'] = $data['system_prefix'] ?: null;
        }

        if (array_key_exists('webhook_url', $data)) {
            $attributes['webhook_url'] = $data['webhook_url'] ?: null;
        }

        if (array_key_exists('webhook_secret', $data) && $data['webhook_secret'] !== null) {
            $attributes['webhook_secret'] = $data['webhook_secret'];
        } elseif (! isset($client->webhook_secret) && ! empty($data['webhook_url'])) {
            $attributes['webhook_secret'] = $client->plain_secret;
        }

        if ($attributes !== []) {
            $client->update($attributes);
        }
    }

    /**
     * @return array<int, string>
     */
    private function redirectUrisFrom(string|array $redirectUris): array
    {
        if (is_array($redirectUris)) {
            return array_values(array_filter(array_map('trim', $redirectUris)));
        }

        return str($redirectUris)
            ->replace([PHP_EOL, "\r"], "\n")
            ->explode("\n")
            ->map(fn (string $redirectUri): string => trim($redirectUri))
            ->filter()
            ->values()
            ->all();
    }
}
