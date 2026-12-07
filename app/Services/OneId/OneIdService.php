<?php

namespace App\Services\OneId;

use App\Models\Setting;
use App\Support\UrlSafetyValidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneIdService
{
    public function getDiscovery(): array
    {
        $baseUrl = rtrim((string) Setting::getValue('oneid_base_url', ''), '/');
        if ($baseUrl === '' || ! UrlSafetyValidator::isPublicUrlSafe($baseUrl)) {
            return [];
        }

        $cacheKey = 'oneid_discovery_' . md5($baseUrl);
        $staleKey = $cacheKey . '_stale';

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && !empty($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout(3)
                ->withOptions(['allow_redirects' => false])
                ->acceptJson()
                ->get("{$baseUrl}/.well-known/openid-configuration");

            if ($response->successful()) {
                $data = $response->json() ?? [];
                if (is_array($data) && !empty($data)) {
                    Cache::put($cacheKey, $data, 300);
                    Cache::put($staleKey, $data, 86400);
                    return $data;
                }
            }
        } catch (Throwable $e) {
            Log::warning('OneID Discovery fetch failed: ' . $e->getMessage());
        }

        return (array) (Cache::get($staleKey) ?? []);
    }

    /**
     * Get active social providers configured in OneID (e.g. ['google', 'facebook']).
     *
     * @return array<int, string>
     */
    public function getSupportedSocialProviders(): array
    {
        if (!Setting::getBool('oneid_enabled', false) || Setting::getValue('auth_strategy', 'local_only') === 'local_only') {
            return [];
        }

        $discovery = $this->getDiscovery();

        return array_values(array_map('strtolower', (array) ($discovery['idp_hint_providers_supported'] ?? [])));
    }

    /**
     * Get full details of active social providers for dynamic button rendering.
     *
     * @return array<int, array{key: string, name: string, icon: string}>
     */
    public function getSupportedSocialProviderDetails(): array
    {
        if (!Setting::getBool('oneid_enabled', false) || Setting::getValue('auth_strategy', 'local_only') === 'local_only') {
            return [];
        }

        $discovery = $this->getDiscovery();
        $details = (array) ($discovery['idp_hint_providers_details'] ?? []);

        if (!empty($details)) {
            return $details;
        }

        $keys = (array) ($discovery['idp_hint_providers_supported'] ?? []);
        $fallback = [];
        foreach ($keys as $key) {
            $fallback[] = [
                'key'  => (string) $key,
                'name' => ucfirst((string) $key),
                'icon' => (string) $key,
            ];
        }

        return $fallback;
    }

    public function isSocialProviderAvailable(string $provider): bool
    {
        return in_array(strtolower($provider), $this->getSupportedSocialProviders(), true);
    }

    public function clearDiscoveryCache(?string $baseUrl = null): void
    {
        $url = rtrim((string) ($baseUrl ?? Setting::getValue('oneid_base_url', '')), '/');
        if ($url !== '') {
            $key = 'oneid_discovery_' . md5($url);
            Cache::forget($key);
            Cache::forget($key . '_stale');
        }
    }
}
