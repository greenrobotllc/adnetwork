<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Calls a game backend's reward callback (PROTOCOL.md §7), retrying with
 * backoff for up to a day.
 */
class SendRewardCallback implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 10;

    public function __construct(public string $unitKey, public string $url) {}

    /** @return list<int> seconds: 10 s … ~12 h */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 1800, 3600, 7200, 14400, 28800, 43200];
    }

    public function handle(): void
    {
        $host = parse_url($this->url, PHP_URL_HOST);
        $ip = $host !== null && filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname((string) $host);
        if ($host === null || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException("Reward callback URL for unit {$this->unitKey} resolves to a disallowed address");
        }

        $response = Http::timeout(10)->connectTimeout(5)
            ->withUserAgent('Liberty-AdNetwork-SSV/1')
            ->withOptions(['allow_redirects' => false])
            ->get($this->url);

        if (! $response->successful()) {
            throw new RuntimeException("Reward callback for unit {$this->unitKey} answered HTTP {$response->status()}");
        }
    }
}
