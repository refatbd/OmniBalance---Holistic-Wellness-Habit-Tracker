<?php

namespace App\Rules;

use App\Services\DisposableEmailService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || trim($value) === '') {
            return;
        }

        if (app(DisposableEmailService::class)->isBlocked($value)) {
            $fail(__('messages.disposable_email_blocked') !== 'messages.disposable_email_blocked'
                ? __('messages.disposable_email_blocked')
                : 'Temporary or disposable email addresses are not allowed. Please use a permanent email.');
        }
    }
}
