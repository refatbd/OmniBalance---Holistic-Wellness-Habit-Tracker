<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OneIdWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $clientSecret = Setting::getSecret('oneid_client_secret');
        $signature = (string) $request->header('X-OneID-Signature', '');
        $payload = $request->getContent();

        if ($clientSecret === '' || $signature === '') {
            SecurityAuditLogger::record('webhook.oneid.rejected', 'failure', null, 'webhook', null, ['reason' => 'missing_signature'], $request);

            return response()->json(['error' => 'Invalid webhook signature.'], 401);
        }

        // Require fresh timestamp (±300s) to block replay attacks even if cache expires.
        $tsHeader = trim((string) $request->header('X-OneID-Timestamp', ''));
        if ($tsHeader === '') {
            SecurityAuditLogger::record('webhook.oneid.missing_timestamp', 'failure', null, 'webhook', null, [], $request);

            return response()->json(['error' => 'Missing webhook timestamp.'], 401);
        }

        $ts = is_numeric($tsHeader) ? (int) $tsHeader : strtotime($tsHeader);
        if (! $ts || abs(time() - $ts) > 300) {
            SecurityAuditLogger::record('webhook.oneid.stale', 'failure', null, 'webhook', null, ['timestamp' => $tsHeader], $request);

            return response()->json(['error' => 'Stale webhook timestamp.'], 401);
        }

        $expectedSignature = hash_hmac('sha256', $payload, $clientSecret);
        if (! hash_equals($expectedSignature, $signature)) {
            SecurityAuditLogger::record('webhook.oneid.rejected', 'failure', null, 'webhook', null, ['reason' => 'invalid_hmac'], $request);

            return response()->json(['error' => 'Invalid webhook signature.'], 401);
        }

        $dedupKey = 'oneid_webhook_dedup:'.hash('sha256', $payload);
        if (! Cache::add($dedupKey, 1, now()->addDays(30))) {
            return response()->json(['received' => true, 'duplicate' => true]);
        }

        $event = (string) $request->input('event', '');
        $sub = $request->input('data.sub') ?? $request->input('data.uuid');

        if ($sub) {
            $user = User::where('oneid_sub', $sub)->first();
            if ($user && ! $user->isAdmin()) {
                if (in_array($event, ['user.suspended', 'user.deleted', 'session.revoked'], true)) {
                    if (Schema::hasTable('oneid_sso_tokens')) {
                        DB::table('oneid_sso_tokens')->where('user_id', $user->id)->delete();
                    }
                    $user->revokeAllPersistence(null, $event !== 'session.revoked');
                    if ($event === 'user.suspended') {
                        $user->forceFill(['is_suspended' => true])->save();
                    }
                    Cache::put("omnibalance.user_revoked.{$user->id}", true, now()->addDays(7));
                } elseif ($event === 'user.unsuspended') {
                    $user->forceFill(['is_suspended' => false])->save();
                    Cache::forget("omnibalance.user_revoked.{$user->id}");
                }

                SecurityAuditLogger::record('webhook.oneid.'.$event, 'success', null, 'user', $user->id, ['event' => $event], $request);
            }
        }

        return response()->json(['received' => true]);
    }
}
