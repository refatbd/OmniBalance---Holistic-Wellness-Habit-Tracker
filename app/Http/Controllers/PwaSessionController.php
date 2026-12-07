<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Durable PWA session resume.
 *
 * Restores a login whose session/remember cookies were lost because Android
 * Force-Stop killed Chrome before it flushed its (in-memory, batched) cookie
 * store to disk. The replayable secret lives in IndexedDB on the client — the
 * only client store reliably committed before a force-stop — and is exchanged
 * here for a fresh authenticated session, then rotated.
 */
class PwaSessionController extends Controller
{
    /** Token lifetime; refreshed (rotated) on every use, so an active PWA never expires. */
    private const TTL_DAYS = 365;

    /** Keep at most this many live tokens per user (multi-device) to bound attack surface. */
    private const MAX_PER_USER = 5;

    /**
     * Issue a fresh resume token for a user and return the plaintext
     * "selector:validator". Only the validator hash is persisted. The plaintext
     * is shown to the client exactly once (flashed after login, or returned by
     * resume() on rotation).
     */
    public static function issueFor(User $user): string
    {
        // Privileged admin accounts must never receive passwordless durable PWA resume tokens.
        if ($user->isAdmin()) {
            return '';
        }

        $selector  = Str::random(24);
        $validator = Str::random(48);

        $ttlDays = max(1, min(730, (int) (Setting::get('pwa_token_ttl_days') ?: self::TTL_DAYS)));
        $maxPerUser = max(1, min(20, (int) (Setting::get('pwa_max_tokens_per_user') ?: self::MAX_PER_USER)));

        DB::table('pwa_resume_tokens')->insert([
            'user_id'    => $user->id,
            'selector'   => $selector,
            'validator'  => hash('sha256', $validator),
            'expires_at' => Carbon::now()->addDays($ttlDays),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        // Housekeeping: drop this user's expired tokens and cap to the newest few.
        DB::table('pwa_resume_tokens')
            ->where('user_id', $user->id)
            ->where('expires_at', '<', Carbon::now())
            ->delete();

        $keep = DB::table('pwa_resume_tokens')
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit($maxPerUser)
            ->pluck('id');

        DB::table('pwa_resume_tokens')
            ->where('user_id', $user->id)
            ->whereNotIn('id', $keep)
            ->delete();

        return $selector . ':' . $validator;
    }

    /**
     * Replay a resume token to silently re-establish the session.
     * No `auth` middleware (the session is exactly what's missing) and CSRF-exempt
     * (the token IS the credential). Rate-limited at the route.
     */
    public function resume(Request $request)
    {
        // Defend against Login CSRF: require JSON payload and same-origin fetch metadata.
        if (! $request->isJson()) {
            return response()->json(['ok' => false], 415);
        }

        $fetchSite = strtolower((string) $request->header('Sec-Fetch-Site', ''));
        if ($fetchSite !== '' && ! in_array($fetchSite, ['same-origin', 'none'], true)) {
            return response()->json(['ok' => false], 403);
        }

        $origin = (string) $request->header('Origin', '');
        if ($origin !== '') {
            $originHost = parse_url($origin, PHP_URL_HOST);
            if (! is_string($originHost) || ! hash_equals(strtolower($request->getHost()), strtolower($originHost))) {
                return response()->json(['ok' => false], 403);
            }
        }

        $raw = (string) $request->input('token', '');
        if (! str_contains($raw, ':')) {
            return response()->json(['ok' => false], 401);
        }

        [$selector, $validator] = explode(':', $raw, 2);

        $row = DB::table('pwa_resume_tokens')->where('selector', $selector)->first();
        if (! $row) {
            return response()->json(['ok' => false], 401);
        }

        // Expired → clean up and reject.
        if (Carbon::parse($row->expires_at)->isPast()) {
            DB::table('pwa_resume_tokens')->where('id', $row->id)->delete();
            return response()->json(['ok' => false], 401);
        }

        // Constant-time compare. A selector hit with the WRONG validator means
        // this token was already rotated (stale) or someone is guessing — treat
        // it as compromise and revoke every token for the user, forcing a real
        // login on all devices.
        if (! hash_equals($row->validator, hash('sha256', $validator))) {
            DB::table('pwa_resume_tokens')->where('user_id', $row->user_id)->delete();
            Log::warning('PWA resume token mismatch/reuse — revoked all tokens', [
                'user_id' => $row->user_id, 'ip' => $request->ip(),
            ]);
            return response()->json(['ok' => false], 401);
        }

        $user = User::find($row->user_id);
        if (! $user || $user->isAdmin() || $user->is_suspended || \Illuminate\Support\Facades\Cache::has("omnibalance.user_revoked.{$user->id}")) {
            DB::table('pwa_resume_tokens')->where('id', $row->id)->delete();
            return response()->json(['ok' => false], 401);
        }

        // Single-use rotation: consume this token, mint a new one.
        DB::table('pwa_resume_tokens')->where('id', $row->id)->delete();
        $newToken = self::issueFor($user);

        Auth::login($user, true); // re-issues the long-lived remember cookie too
        $request->session()->regenerate();

        Log::info('PWA session resumed via durable token', [
            'user_id' => $user->id, 'ip' => $request->ip(),
        ]);

        return response()->json(['ok' => true, 'token' => $newToken]);
    }
}
