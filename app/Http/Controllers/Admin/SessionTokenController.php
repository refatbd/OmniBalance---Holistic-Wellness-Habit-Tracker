<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\OperationalSettings;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SessionTokenController extends Controller
{
    public function index(Request $request): View
    {
        $hasTokens = Schema::hasTable('pwa_resume_tokens');
        $hasSessions = Schema::hasTable('sessions');

        $tokens = $hasTokens
            ? DB::table('pwa_resume_tokens')
                ->leftJoin('users', 'users.id', '=', 'pwa_resume_tokens.user_id')
                ->orderByDesc('pwa_resume_tokens.id')
                ->limit(100)
                ->get([
                    'pwa_resume_tokens.id',
                    'pwa_resume_tokens.user_id',
                    'pwa_resume_tokens.selector',
                    'pwa_resume_tokens.expires_at',
                    'pwa_resume_tokens.updated_at',
                    'pwa_resume_tokens.created_at',
                    'users.name as user_name',
                    'users.email as user_email',
                    'users.role as user_role',
                ])
                ->map(function ($row) {
                    $row->selector_preview = substr((string) $row->selector, 0, 8) . '…';
                    $row->masked_email = SecurityAuditLogger::maskEmail((string) ($row->user_email ?? ''));
                    $row->is_expired = $row->expires_at && Carbon::parse($row->expires_at)->isPast();
                    return $row;
                })
            : collect();

        $currentSessionId = $request->session()->getId();
        $sessions = $hasSessions
            ? DB::table('sessions')
                ->leftJoin('users', 'users.id', '=', 'sessions.user_id')
                ->orderByDesc('sessions.last_activity')
                ->limit(100)
                ->get([
                    'sessions.id',
                    'sessions.user_id',
                    'sessions.ip_address',
                    'sessions.user_agent',
                    'sessions.last_activity',
                    'users.name as user_name',
                    'users.email as user_email',
                    'users.role as user_role',
                ])
                ->map(function ($row) use ($currentSessionId) {
                    $row->id_preview = substr((string) $row->id, 0, 10) . '…';
                    $row->is_current = hash_equals((string) $currentSessionId, (string) $row->id);
                    $row->masked_email = SecurityAuditLogger::maskEmail((string) ($row->user_email ?? ''));
                    $row->last_seen_at = Carbon::createFromTimestamp((int) $row->last_activity);
                    return $row;
                })
            : collect();

        return view('admin.sessions', [
            'hasTokens' => $hasTokens,
            'hasSessions' => $hasSessions,
            'sessionDriver' => (string) config('session.driver', 'database'),
            'tokens' => $tokens,
            'sessions' => $sessions,
            'pwaTokenTtlDays' => OperationalSettings::pwaTokenTtlDays(),
            'pwaMaxTokensPerUser' => OperationalSettings::pwaMaxTokensPerUser(),
            'sessionLifetimeMinutes' => OperationalSettings::sessionLifetimeMinutes(),
        ]);
    }

    public function revokeToken(Request $request, int $id): RedirectResponse
    {
        if (Schema::hasTable('pwa_resume_tokens')) {
            $token = DB::table('pwa_resume_tokens')->where('id', $id)->first(['id', 'user_id', 'selector']);
            if ($token) {
                DB::table('pwa_resume_tokens')->where('id', $id)->delete();
                SecurityAuditLogger::record('admin.pwa_token.revoked', 'success', Auth::id(), 'pwa_resume_token', $id, [
                    'target_user_id' => $token->user_id,
                    'selector_prefix' => substr((string) $token->selector, 0, 8),
                ], $request);
            }
        }

        return redirect()->route('admin.sessions')->with('success', 'PWA resume token revoked.');
    }

    public function purgeExpiredTokens(Request $request): RedirectResponse
    {
        $deleted = Schema::hasTable('pwa_resume_tokens')
            ? DB::table('pwa_resume_tokens')->where('expires_at', '<', now())->delete()
            : 0;

        SecurityAuditLogger::record('admin.pwa_tokens.purged', 'success', Auth::id(), 'pwa_resume_tokens', null, ['deleted_count' => $deleted], $request);

        return redirect()->route('admin.sessions')->with('success', "Purged {$deleted} expired PWA resume token(s).");
    }

    public function revokeSession(Request $request, string $id): RedirectResponse
    {
        if (hash_equals($request->session()->getId(), $id)) {
            return redirect()->route('admin.sessions')->with('error', 'Use Log Out to end your own active admin session.');
        }

        if (Schema::hasTable('sessions')) {
            $session = DB::table('sessions')->where('id', $id)->first(['id', 'user_id']);
            if ($session) {
                DB::table('sessions')->where('id', $id)->delete();
                SecurityAuditLogger::record('admin.session.terminated', 'success', Auth::id(), 'session', substr($id, 0, 10), [
                    'target_user_id' => $session->user_id,
                ], $request);
            }
        }

        return redirect()->route('admin.sessions')->with('success', 'Database session terminated.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'pwa_token_ttl_days' => ['required', 'integer', 'min:1', 'max:730'],
            'pwa_max_tokens_per_user' => ['required', 'integer', 'min:1', 'max:20'],
            'session_lifetime_minutes' => ['required', 'integer', 'min:15', 'max:43200'],
        ]);

        foreach ($validated as $key => $val) {
            Setting::updateOrCreate(['key' => $key], ['value' => (string) $val]);
        }

        SecurityAuditLogger::record('admin.sessions.settings_updated', 'success', Auth::id(), 'settings', 'sessions', $validated, $request);

        return redirect()->route('admin.sessions')->with('success', 'Session & PWA token lifetime settings updated.');
    }
}
