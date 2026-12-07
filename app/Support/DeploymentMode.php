<?php

declare(strict_types=1);

namespace App\Support;

class DeploymentMode
{
    public const MODE_A = 'mode_a';
    public const MODE_B = 'mode_b';
    public const MODE_C = 'mode_c';

    public static function current(): string
    {
        if (defined('OMNIBALANCE_DEPLOYMENT_MODE')) {
            return (string) constant('OMNIBALANCE_DEPLOYMENT_MODE');
        }

        $configured = strtolower(trim((string) config('app.deployment_mode', '')));
        if (in_array($configured, [self::MODE_A, self::MODE_B, self::MODE_C], true)) {
            return $configured;
        }

        $publicPath = rtrim(str_replace('\\', '/', public_path()), '/');
        $basePath = rtrim(str_replace('\\', '/', base_path()), '/');

        if ($publicPath === $basePath) {
            return self::MODE_B;
        }

        if ($publicPath === $basePath.'/public') {
            return self::MODE_A;
        }

        return self::MODE_C;
    }

    public static function isModeA(): bool
    {
        return self::current() === self::MODE_A;
    }

    public static function isModeB(): bool
    {
        return self::current() === self::MODE_B;
    }

    public static function isModeC(): bool
    {
        return self::current() === self::MODE_C;
    }

    public static function label(): string
    {
        return match (self::current()) {
            self::MODE_A => 'Mode A (Standard public/ DocumentRoot)',
            self::MODE_C => 'Mode C (Separate public_html + Private Root)',
            default => 'Mode B (Legacy Project-Root Compatibility)',
        };
    }
}
