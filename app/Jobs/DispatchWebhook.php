<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class DispatchWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public readonly string $webhookUrl,
        public readonly string $webhookSecret,
        public readonly array $changes,
    ) {}

    public function handle(): void
    {
        $requestId = Str::uuid()->toString();

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-Webhook-Secret' => $this->webhookSecret,
            'X-Event' => 'authorization.updated',
            'X-Request-Id' => $requestId,
        ])->timeout(10)->post($this->webhookUrl, [
            'event' => 'authorization.updated',
            'occurred_at' => now()->toIso8601String(),
            'request_id' => $requestId,
            'changes' => $this->changes,
        ]);

        if (! $response->successful()) {
            \Log::warning('Webhook delivery failed', [
                'url' => $this->webhookUrl,
                'status' => $response->status(),
                'body' => substr($response->body(), 0, 500),
                'request_id' => $requestId,
            ]);
        }
    }
}
