<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\OperationalSettings;
use App\Support\SecurityAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class QueueMonitorController extends Controller
{
    public function index(): View
    {
        $hasJobs = Schema::hasTable('jobs');
        $hasFailed = Schema::hasTable('failed_jobs');
        $hasBatches = Schema::hasTable('job_batches');

        $pendingJobs = $hasJobs
            ? DB::table('jobs')
                ->orderByDesc('id')
                ->limit(50)
                ->get()
                ->map(function ($job) {
                    $payload = json_decode((string) ($job->payload ?? ''), true);
                    $job->display_name = is_array($payload) ? (string) ($payload['displayName'] ?? 'Queued Job') : 'Queued Job';
                    return $job;
                })
            : collect();

        $failedJobs = $hasFailed
            ? DB::table('failed_jobs')
                ->orderByDesc('failed_at')
                ->limit(50)
                ->get()
                ->map(function ($job) {
                    $payload = json_decode((string) ($job->payload ?? ''), true);
                    $job->display_name = is_array($payload) ? (string) ($payload['displayName'] ?? 'Failed Job') : 'Failed Job';
                    $job->exception_excerpt = Str::limit((string) preg_replace('/\s+/', ' ', (string) ($job->exception ?? '')), 220);
                    return $job;
                })
            : collect();

        return view('admin.queues', [
            'queueDriver' => (string) config('queue.default', 'sync'),
            'hasJobs' => $hasJobs,
            'hasFailed' => $hasFailed,
            'pendingCount' => $hasJobs ? DB::table('jobs')->count() : 0,
            'failedCount' => $hasFailed ? DB::table('failed_jobs')->count() : 0,
            'batchesCount' => $hasBatches ? DB::table('job_batches')->count() : 0,
            'pendingJobs' => $pendingJobs,
            'failedJobs' => $failedJobs,
            'failedRetentionDays' => OperationalSettings::failedJobsRetentionDays(),
            'schedulerChunkSize' => OperationalSettings::schedulerChunkSize(),
            'lowStockCooldownHours' => OperationalSettings::lowStockCooldownHours(),
        ]);
    }

    public function retryFailed(Request $request, string $uuid): RedirectResponse
    {
        $cleanUuid = preg_replace('/[^A-Za-z0-9-]/', '', $uuid) ?: '';
        abort_if($cleanUuid === '', 404);

        Artisan::call('queue:retry', ['id' => [$cleanUuid]]);
        SecurityAuditLogger::record('admin.queue.job_retried', 'success', Auth::id(), 'failed_job', $cleanUuid, [], $request);

        return redirect()->route('admin.queues')->with('success', 'Failed job queued for retry.');
    }

    public function retryAll(Request $request): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);
        SecurityAuditLogger::record('admin.queue.retry_all', 'success', Auth::id(), 'failed_jobs', null, [], $request);

        return redirect()->route('admin.queues')->with('success', 'All failed jobs re-queued.');
    }

    public function forgetFailed(Request $request, string $uuid): RedirectResponse
    {
        $cleanUuid = preg_replace('/[^A-Za-z0-9-]/', '', $uuid) ?: '';
        abort_if($cleanUuid === '', 404);

        Artisan::call('queue:forget', ['id' => $cleanUuid]);
        SecurityAuditLogger::record('admin.queue.job_deleted', 'success', Auth::id(), 'failed_job', $cleanUuid, [], $request);

        return redirect()->route('admin.queues')->with('success', 'Failed job removed.');
    }

    public function flushFailed(Request $request): RedirectResponse
    {
        Artisan::call('queue:flush');
        SecurityAuditLogger::record('admin.queue.flushed', 'success', Auth::id(), 'failed_jobs', null, [], $request);

        return redirect()->route('admin.queues')->with('success', 'All failed job records cleared.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'failed_jobs_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'scheduler_chunk_size' => ['required', 'integer', 'min:25', 'max:1000'],
            'low_stock_cooldown_hours' => ['required', 'integer', 'min:1', 'max:168'],
        ]);

        foreach ($validated as $key => $val) {
            Setting::updateOrCreate(['key' => $key], ['value' => (string) $val]);
        }

        SecurityAuditLogger::record('admin.queue.settings_updated', 'success', Auth::id(), 'settings', 'queues', $validated, $request);

        return redirect()->route('admin.queues')->with('success', 'Queue & scheduler threshold settings saved.');
    }
}
