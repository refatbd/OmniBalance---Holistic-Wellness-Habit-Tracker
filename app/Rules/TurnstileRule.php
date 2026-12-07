<?php

namespace App\Rules;

use App\Models\Setting;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileRule implements ValidationRule
{
    public const DUMMY_TEST_SECRET = '1x0000000000000000000000000000000AA';

    /**
     * Ensure Laravel executes Turnstile validation even when cf-turnstile-response is omitted.
     */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!Setting::getBool('turnstile_enabled', false)) {
            return;
        }

        $secretKey = Setting::getSecret('turnstile_secret_key')
            ?: (string) config('services.turnstile.secret_key', '');

        if ($secretKey === '') {
            $fail(__('Security verification is misconfigured. Please contact the administrator.'));
            return;
        }

        if ($secretKey === self::DUMMY_TEST_SECRET && !app()->isProduction()) {
            return;
        }

        if (!is_string($value) || trim($value) === '') {
            $fail(__('Please complete the security challenge to proceed.'));
            return;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret'   => $secretKey,
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);

            if (!$response->successful() || !($response->json('success') ?? false)) {
                $fail(__('Security verification failed. Please refresh and try again.'));
            }
        } catch (Throwable $e) {
            Log::warning('Turnstile verification service unreachable: ' . $e->getMessage());
            $fail(__('Security verification service is temporarily unavailable. Please try again.'));
        }
    }
}
