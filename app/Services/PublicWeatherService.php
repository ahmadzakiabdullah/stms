<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Current temperature for the public pages, from Open-Meteo.
 *
 * The weather is decoration: a slow or failing API must never hold up a
 * page. Requests use short timeouts and no retries. A failure pauses
 * further attempts for a while, and only one request at a time may refresh
 * the value; everyone else gets the last good reading (or nothing).
 */
class PublicWeatherService
{
    private const KEY = 'public-weather:melaka-current';

    private const LAST_GOOD_KEY = 'public-weather:melaka-current:last-good';

    /** Set after a failed request; while present, no request is made. */
    private const FAILED_KEY = 'public-weather:melaka-current:failed';

    private const LOCK_KEY = 'public-weather:melaka-current:refresh';

    private const FRESH_MINUTES = 15;

    private const LAST_GOOD_HOURS = 24;

    private const BACKOFF_MINUTES = 10;

    private const CONNECT_TIMEOUT_SECONDS = 2;

    private const TIMEOUT_SECONDS = 3;

    public function current(): ?array
    {
        $fresh = $this->normalizeWeather(Cache::get(self::KEY), false);
        if ($fresh !== null) {
            return $fresh;
        }

        // Recently failed: don't make visitors wait on the API again yet.
        if (Cache::has(self::FAILED_KEY)) {
            return $this->lastGood();
        }

        // Another request is already refreshing it.
        $lock = Cache::lock(self::LOCK_KEY, self::CONNECT_TIMEOUT_SECONDS + self::TIMEOUT_SECONDS + 5);
        if (! $lock->get()) {
            return $this->lastGood();
        }

        try {
            $data = $this->fetch();
            Cache::put(self::KEY, $data, now()->addMinutes(self::FRESH_MINUTES));
            Cache::put(self::LAST_GOOD_KEY, $data, now()->addHours(self::LAST_GOOD_HOURS));
            Cache::forget(self::FAILED_KEY);

            return $data;
        } catch (\Throwable $e) {
            Log::warning('Gagal mengambil data cuaca', ['error' => $e->getMessage()]);
            Cache::put(self::FAILED_KEY, true, now()->addMinutes(self::BACKOFF_MINUTES));

            return $this->lastGood();
        } finally {
            $lock->release();
        }
    }

    private function fetch(): array
    {
        try {
            $response = $this->requestCurrent(false);
        } catch (\Throwable $e) {
            if (! str_contains($e->getMessage(), 'cURL error 77')) {
                throw $e;
            }

            // Fallback for environments with broken CA bundle path.
            $response = $this->requestCurrent(true);
        }

        if (! $response->successful() || ! is_numeric($response->json('current.temperature_2m'))) {
            throw new \RuntimeException('Open-Meteo response tidak sah: HTTP '.$response->status());
        }

        return [
            'location' => 'Durian Tunggal',
            'temperature' => (int) round((float) $response->json('current.temperature_2m')),
            'observed_at' => now()->toIso8601String(),
            'is_stale' => false,
        ];
    }

    private function lastGood(): ?array
    {
        return $this->normalizeWeather(Cache::get(self::LAST_GOOD_KEY), true);
    }

    private function requestCurrent(bool $withoutVerifying): Response
    {
        $request = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
            ->timeout(self::TIMEOUT_SECONDS);

        if ($withoutVerifying) {
            $request = $request->withoutVerifying();
        }

        return $request->get('https://api.open-meteo.com/v1/forecast', [
            'latitude' => 2.3139,
            'longitude' => 102.2802,
            'current' => 'temperature_2m',
            'timezone' => 'Asia/Kuala_Lumpur',
        ]);
    }

    private function isValidWeather(mixed $value): bool
    {
        return is_array($value)
            && isset($value['location'])
            && is_string($value['location'])
            && is_numeric($value['temperature'] ?? null);
    }

    private function normalizeWeather(mixed $value, bool $isStale): ?array
    {
        if (! $this->isValidWeather($value)) {
            return null;
        }

        return [
            'location' => trim($value['location']) !== '' ? $value['location'] : 'Melaka',
            'temperature' => (int) round((float) $value['temperature']),
            'observed_at' => isset($value['observed_at']) && is_string($value['observed_at'])
                ? $value['observed_at']
                : null,
            'is_stale' => $isStale,
        ];
    }
}
