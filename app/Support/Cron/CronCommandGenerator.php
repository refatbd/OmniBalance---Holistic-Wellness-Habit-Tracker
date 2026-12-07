<?php

declare(strict_types=1);

namespace App\Support\Cron;

use Throwable;

/** Builds complete copy-ready crontab entries and one-off terminal test commands. */
class CronCommandGenerator
{
    public function __construct(private readonly BackgroundArtisan $launcher) {}

    /**
     * @return array{
     *   has_token: bool,
     *   cli: string,
     *   curl: string,
     *   wget: string,
     *   direct_url: string,
     *   terminal: array{cli: string, curl: string, wget: string, direct_url: string}
     * }
     */
    public function commands(): array
    {
        $rawToken = trim((string) config('app.cron_secret', ''));
        $hasToken = $rawToken !== '';
        $token = $hasToken ? $rawToken : 'YOUR_CRON_TOKEN';
        $url = route('cron.run');
        $connectTimeout = max(1, (int) config('cron.http_connect_timeout', 10));
        $maxTime = max($connectTimeout, (int) config('cron.http_max_time', 20));
        $directUrl = $url.'?token='.rawurlencode($token);

        try {
            $php = $this->launcher->phpBinary();
        } catch (Throwable) {
            $php = 'php';
        }

        $pathArg = escapeshellarg(base_path());
        $phpArg = escapeshellarg($php);

        return [
            'has_token' => $hasToken,
            'cli' => sprintf(
                '* * * * * cd %s && %s artisan schedule:run >> storage/logs/scheduler.log 2>&1',
                $pathArg,
                $phpArg,
            ),
            'curl' => sprintf(
                '* * * * * curl -fsS --connect-timeout %d --max-time %d -o /dev/null -H "Authorization: Bearer %s" "%s" > /dev/null 2>&1',
                $connectTimeout,
                $maxTime,
                $token,
                $url,
            ),
            'wget' => sprintf(
                '* * * * * wget -qO- --connect-timeout=%d --read-timeout=%d --timeout=%d --tries=1 --header="Authorization: Bearer %s" "%s" > /dev/null 2>&1',
                $connectTimeout,
                $maxTime,
                $maxTime,
                $token,
                $url,
            ),
            'direct_url' => $directUrl,
            'terminal' => [
                'cli' => sprintf('cd %s && %s artisan schedule:run -v', $pathArg, $phpArg),
                'curl' => sprintf(
                    'curl --silent --show-error --fail-with-body --connect-timeout %d --max-time %d -H "Accept: text/plain" -H "Authorization: Bearer %s" -H "X-Cron-Mode: manual" --write-out "\\nHTTP %%{http_code}\\n" "%s"',
                    $connectTimeout,
                    $maxTime,
                    $token,
                    $url,
                ),
                'wget' => sprintf(
                    'wget -qO- --server-response --timeout=%d --header="Accept: text/plain" --header="Authorization: Bearer %s" --header="X-Cron-Mode: manual" "%s"',
                    $maxTime,
                    $token,
                    $url,
                ),
                'direct_url' => sprintf(
                    'curl --silent --show-error --fail-with-body --connect-timeout %d --max-time %d -H "X-Cron-Mode: manual" --write-out "\\nHTTP %%{http_code}\\n" "%s"',
                    $connectTimeout,
                    $maxTime,
                    $directUrl,
                ),
            ],
        ];
    }
}
