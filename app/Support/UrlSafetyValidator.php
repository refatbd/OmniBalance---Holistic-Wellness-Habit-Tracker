<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

class UrlSafetyValidator
{
    public static function validateExternalUrl(string $url, ?bool $allowHttpInNonProd = null): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new InvalidArgumentException('Invalid external URL format.');
        }

        $allowHttp = $allowHttpInNonProd ?? ! app()->isProduction();
        $scheme = strtolower((string) $parts['scheme']);
        $allowedSchemes = $allowHttp ? ['https', 'http'] : ['https'];
        if (! in_array($scheme, $allowedSchemes, true)) {
            throw new InvalidArgumentException('External URL scheme must use HTTPS.');
        }

        if ((bool) config('app.allow_private_sso_urls', false)) {
            return $trimmed;
        }

        $host = strtolower(trim((string) $parts['host'], '[]'));
        if (in_array($host, ['localhost', 'localhost.localdomain', 'ip6-localhost', 'ip6-loopback'], true)
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.local')) {
            throw new InvalidArgumentException('Internal or loopback hostnames are not permitted.');
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            if (! self::isPublicIp($host)) {
                throw new InvalidArgumentException('Private, loopback, link-local, or metadata IP addresses are not permitted.');
            }

            return $trimmed;
        }

        $ips = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = (string) $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = (string) $record['ipv6'];
                }
            }
        }

        if ($ips === []) {
            $ipv4 = @gethostbynamel($host);
            if (is_array($ipv4)) {
                $ips = $ipv4;
            }
        }

        if ($ips === [] && app()->isProduction()) {
            throw new InvalidArgumentException('Target hostname could not be resolved safely.');
        }

        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new InvalidArgumentException('Target hostname resolves to a private or restricted IP address.');
            }
        }

        return $trimmed;
    }

    public static function isPublicUrlSafe(string $url): bool
    {
        try {
            self::validateExternalUrl($url);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }
}
