<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Cron\BackgroundArtisan;
use App\Support\Cron\SchedulerHealth;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Safe, stateless URL-cron bridge.
 *
 * Authenticates via Bearer token (or legacy X-Cron-Token / query token),
 * applies a 50s launch gate, starts detached low-priority PHP CLI, and returns
 * HTTP 202. Missing or invalid credentials receive a stealthy HTTP 404.
 */
class CronRunController extends Controller
{
    public function __invoke(Request $request, BackgroundArtisan $launcher, SchedulerHealth $health): Response
    {
        $expected = trim((string) config('app.cron_secret', ''));
        $provided = $this->providedToken($request);

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return $this->plain('Not Found.', 404);
        }

        $isManual = strtolower(trim((string) $request->header('X-Cron-Mode', ''))) === 'manual';
        $gateSeconds = max(5, (int) config('cron.launch_gate_seconds', 50));
        $gateKey = 'omnibalance:cron-launch:'.($isManual ? 'manual:' : '').sha1(base_path());

        try {
            $gateAcquired = Cache::add($gateKey, now()->timestamp, $gateSeconds);
        } catch (Throwable $e) {
            Log::error('URL cron launch gate failed.', ['exception' => $e]);

            return $this->plain('CRON LAUNCH FAILED: the cache lock is unavailable.', 503);
        }

        if (! $gateAcquired) {
            return $this->plain('ALREADY QUEUED', 202);
        }

        $baseCommand = trim((string) config('cron.command', 'cron:run'));
        $commandToRun = $isManual && ! str_contains($baseCommand, '--manual')
            ? $baseCommand.' --manual'
            : $baseCommand;

        $result = $launcher->launch($commandToRun);

        if (! $result['ok']) {
            try {
                Cache::forget($gateKey);
            } catch (Throwable) {
                // Preserve the original launch failure.
            }

            if ($isManual) {
                try {
                    $health->recordTick(true, 'manual-http-failed');
                } catch (Throwable) {
                    // Best-effort manual stamp only.
                }
            }

            Log::error('URL cron could not launch detached PHP CLI.', [
                'message' => $result['message'],
                'manual' => $isManual,
            ]);

            return $this->plain('CRON LAUNCH FAILED: '.$result['message'], 503);
        }

        Log::info('URL cron accepted.', [
            'method' => $result['method'],
            'pid' => $result['pid'],
            'manual' => $isManual,
        ]);

        return $this->plain('ACCEPTED', 202);
    }

    private function providedToken(Request $request): string
    {
        $bearer = trim((string) $request->bearerToken());
        if ($bearer !== '') {
            return $bearer;
        }

        $legacyHeader = trim((string) $request->header('X-Cron-Token', ''));
        if ($legacyHeader !== '') {
            return $legacyHeader;
        }

        return trim((string) $request->query('token', ''));
    }

    private function plain(string $body, int $status): Response
    {
        return response($body, $status)
            ->header('Content-Type', 'text/plain; charset=UTF-8')
            ->header('X-Robots-Tag', 'noindex, nofollow, noarchive')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Fri, 01 Jan 1990 00:00:00 GMT')
            ->header('CDN-Cache-Control', 'no-store')
            ->header('Cloudflare-CDN-Cache-Control', 'no-store')
            ->header('X-Accel-Expires', '0');
    }
}
