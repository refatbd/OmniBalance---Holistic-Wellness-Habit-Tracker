<?php

namespace App\Services\OneId;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class OneIdProvisioningService
{
    protected function baseUrl(): string
    {
        return rtrim((string) Setting::getValue('oneid_base_url', ''), '/');
    }

    protected function isConfigured(): bool
    {
        return Setting::getBool('oneid_enabled', false)
            && $this->baseUrl() !== ''
            && (string) Setting::getValue('oneid_client_id', '') !== ''
            && Setting::getSecret('oneid_client_secret') !== '';
    }

    protected function client(): PendingRequest
    {
        return Http::timeout(8)
            ->withOptions(['allow_redirects' => false])
            ->withHeaders([
                'X-Client-ID'     => (string) Setting::getValue('oneid_client_id', ''),
                'X-Client-Secret' => Setting::getSecret('oneid_client_secret'),
                'Accept'          => 'application/json',
            ]);
    }

    /**
     * Push a locally created or updated user to OneID via Server-to-Server Provisioning API.
     *
     * @return array{synced: bool, reason?: string, status?: int, error?: string, response?: array}
     */
    public function syncLocalUserToOneId(User $user, ?string $plainPassword = null): array
    {
        if (!Setting::getBool('oneid_sync_local_to_oneid', false) || !$this->isConfigured()) {
            return ['synced' => false, 'reason' => 'Sync disabled or OneID unconfigured'];
        }

        if ($user->role === 'admin') {
            return ['synced' => false, 'reason' => 'Admin accounts remain strictly local'];
        }

        $payload = [
            'sub'                => $user->oneid_sub,
            'name'               => $user->name,
            'email'              => $user->email,
            'country'            => $user->country ?: 'BD',
            'phone'              => $user->phone,
            'phone_country_code' => $user->phone_country_code ?: '+880',
            'email_verified'     => !is_null($user->email_verified_at),
            'send_invitation'    => false,
            'allow_existing'     => true,
        ];

        if (!empty($plainPassword)) {
            $payload['password'] = $plainPassword;
        }

        try {
            $response = $this->client()->post($this->baseUrl() . '/api/v1/provisioning/users', $payload);

            if ($response->successful()) {
                $responseData = $response->json() ?? [];
                $remoteSub = $responseData['data']['sub'] ?? null;
                if ($remoteSub && $user->oneid_sub !== $remoteSub) {
                    $user->update(['oneid_sub' => $remoteSub]);
                }

                return ['synced' => true, 'response' => $responseData];
            }

            Log::warning('OneID Provisioning Sync returned error', [
                'status' => $response->status(),
                'body'   => $response->json() ?? $response->body(),
            ]);

            return ['synced' => false, 'status' => $response->status(), 'error' => (string) $response->json('message')];
        } catch (Throwable $e) {
            Log::error('OneID Provisioning Sync Exception: ' . $e->getMessage());
            return ['synced' => false, 'error' => $e->getMessage()];
        }
    }

    public function provisionWithPassword(User $user, string $plainPassword): ?string
    {
        if (Setting::getValue('auth_strategy', 'local_only') === 'local_only' || !$this->isConfigured()) {
            return null;
        }

        if ($user->role === 'admin') {
            return null;
        }

        try {
            $res = $this->client()->post($this->baseUrl() . '/api/v1/provisioning/users', [
                'name'               => $user->name,
                'email'              => $user->email,
                'password'           => $plainPassword,
                'phone'              => $user->phone,
                'phone_country_code' => $user->phone_country_code ?: '+880',
                'country'            => $user->country ?: 'BD',
                'role'               => 'user',
                'send_invitation'    => false,
                'allow_existing'     => true,
            ]);

            if ($res->successful()) {
                $sub = $res->json('data.sub');
                if ($sub) {
                    $user->update(['oneid_sub' => $sub]);
                }
                return $sub;
            }
        } catch (Throwable $e) {
            Log::warning('OneID provisionWithPassword failed: ' . $e->getMessage());
        }

        return null;
    }

    public function updatePassword(User $user, string $newPassword): bool
    {
        if (!$user->oneid_sub || Setting::getValue('auth_strategy', 'local_only') === 'local_only' || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->put($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}", [
                'password' => $newPassword,
            ]);
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID updatePassword failed: ' . $e->getMessage());
            return false;
        }
    }

    public function updateProfile(User $user): bool
    {
        if (!$user->oneid_sub || Setting::getValue('auth_strategy', 'local_only') === 'local_only' || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->put($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}", [
                'name'               => $user->name,
                'phone'              => $user->phone,
                'phone_country_code' => $user->phone_country_code ?: '+880',
                'country'            => $user->country ?: 'BD',
            ]);
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID updateProfile failed: ' . $e->getMessage());
            return false;
        }
    }

    public function sendPasswordReset(User $user): bool
    {
        if (!$user->oneid_sub || Setting::getValue('auth_strategy', 'local_only') === 'local_only' || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->post($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}/invite");
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID sendPasswordReset failed: ' . $e->getMessage());
            return false;
        }
    }

    public function suspend(User $user): bool
    {
        if (!$user->oneid_sub || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->post($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}/suspend");
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID suspend failed: ' . $e->getMessage());
            return false;
        }
    }

    public function unsuspend(User $user): bool
    {
        if (!$user->oneid_sub || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->post($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}/unsuspend");
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID unsuspend failed: ' . $e->getMessage());
            return false;
        }
    }

    public function delete(User $user): bool
    {
        if (!$user->oneid_sub || !$this->isConfigured()) {
            return false;
        }

        try {
            $res = $this->client()->delete($this->baseUrl() . "/api/v1/provisioning/users/{$user->oneid_sub}");
            return $res->successful();
        } catch (Throwable $e) {
            Log::warning('OneID delete failed: ' . $e->getMessage());
            return false;
        }
    }
}
