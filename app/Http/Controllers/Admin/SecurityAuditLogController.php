<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SecurityAuditLog;
use App\Models\Setting;
use App\Support\OperationalSettings;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SecurityAuditLogController extends Controller
{
    public function index(Request $request): View
    {
        $hasTable = Schema::hasTable('security_audit_logs');
        $eventFilter = trim((string) $request->query('event', ''));
        $search = trim((string) $request->query('q', ''));

        $logs = collect();
        $events = [];

        if ($hasTable) {
            $query = SecurityAuditLog::query()
                ->leftJoin('users', 'users.id', '=', 'security_audit_logs.actor_user_id')
                ->select('security_audit_logs.*', 'users.email as actor_email_raw')
                ->orderByDesc('security_audit_logs.id');

            if ($eventFilter !== '') {
                $query->where('security_audit_logs.event_type', $eventFilter);
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('security_audit_logs.event_type', 'like', '%' . $search . '%')
                        ->orWhere('security_audit_logs.target_type', 'like', '%' . $search . '%')
                        ->orWhere('security_audit_logs.ip_address', 'like', '%' . $search . '%');
                });
            }

            $logs = $query->paginate(25)->withQueryString();
            $logs->getCollection()->transform(function (SecurityAuditLog $row) {
                $row->setAttribute('masked_actor', $row->actor_email_raw
                    ? SecurityAuditLogger::maskEmail((string) $row->actor_email_raw)
                    : ($row->actor_user_id ? 'User #' . $row->actor_user_id : 'system'));
                return $row;
            });

            $events = SecurityAuditLog::query()
                ->select('event_type')
                ->distinct()
                ->orderBy('event_type')
                ->pluck('event_type')
                ->all();
        }

        return view('admin.audit-logs', [
            'hasTable' => $hasTable,
            'logs' => $logs,
            'events' => $events,
            'eventFilter' => $eventFilter,
            'search' => $search,
            'retentionDays' => OperationalSettings::auditLogRetentionDays(),
            'autoPruneEnabled' => OperationalSettings::autoPruneEnabled(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'audit_log_retention_days' => ['required', 'integer', 'min:7', 'max:3650'],
            'auto_prune_enabled' => ['nullable', 'boolean'],
        ]);

        Setting::updateOrCreate(['key' => 'audit_log_retention_days'], ['value' => (string) $validated['audit_log_retention_days']]);
        Setting::updateOrCreate(['key' => 'auto_prune_enabled'], ['value' => $request->boolean('auto_prune_enabled') ? '1' : '0']);

        SecurityAuditLogger::record(
            'admin.audit_logs.settings_updated',
            'success',
            Auth::id(),
            'settings',
            'audit_logs',
            [
                'retention_days' => (int) $validated['audit_log_retention_days'],
                'auto_prune' => $request->boolean('auto_prune_enabled'),
            ],
            $request
        );

        return redirect()->route('admin.audit-logs')->with('success', 'Audit log retention settings updated.');
    }

    public function prune(Request $request): RedirectResponse
    {
        $days = OperationalSettings::auditLogRetentionDays();
        $pruned = SecurityAuditLog::pruneOlderThan($days);

        SecurityAuditLogger::record(
            'admin.audit_logs.pruned',
            'success',
            Auth::id(),
            'security_audit_logs',
            null,
            [
                'retention_days' => $days,
                'deleted_count' => $pruned,
            ],
            $request
        );

        return redirect()->route('admin.audit-logs')->with('success', "Pruned {$pruned} audit log record(s) older than {$days} day(s).");
    }
}
