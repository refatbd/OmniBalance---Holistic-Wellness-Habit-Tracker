<?php

namespace App\Http\Controllers;

use App\Support\UrlSafetyValidator;
use Illuminate\Http\Request;
use InvalidArgumentException;

class PushSubscriptionController extends Controller
{
    private const MAX_SUBSCRIPTIONS_PER_USER = 10;

    public function update(Request $request)
    {
        $validated = $request->validate([
            'endpoint'    => ['required', 'string', 'url:https', 'max:1000'],
            'keys.p256dh' => ['nullable', 'string', 'max:512'],
            'keys.auth'   => ['nullable', 'string', 'max:512'],
        ]);

        try {
            UrlSafetyValidator::validateExternalUrl((string) $validated['endpoint'], false);
        } catch (InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $user = $request->user();
        $user->updatePushSubscription(
            (string) $validated['endpoint'],
            $validated['keys']['p256dh'] ?? null,
            $validated['keys']['auth'] ?? null
        );

        // Cap active endpoints per user to prevent unbounded push fan-out bloat
        $keepIds = $user->pushSubscriptions()
            ->orderByDesc('id')
            ->limit(self::MAX_SUBSCRIPTIONS_PER_USER)
            ->pluck('id');
        if ($keepIds->isNotEmpty()) {
            $user->pushSubscriptions()->whereNotIn('id', $keepIds)->delete();
        }

        return response()->json(['success' => true]);
    }
}