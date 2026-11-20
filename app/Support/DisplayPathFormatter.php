<?php

declare(strict_types=1);

namespace App\Support;

final class DisplayPathFormatter
{
    public static function shorten(?string $path): string
    {
        if ($path === null || trim($path) === '') {
            return '—';
        }

        $normalized = str_replace('\\', '/', trim($path));
        $homeDirectory = self::resolveHomeDirectory();

        if ($homeDirectory !== null && str_starts_with(strtolower($normalized), strtolower($homeDirectory))) {
            $relative = ltrim(substr($normalized, strlen($homeDirectory)), '/');

            return $relative === '' ? '~' : '~/'.$relative;
        }

        $maskedWindows = preg_replace('#^[A-Za-z]:/Users/[^/]+/#i', '~/', $normalized);

        if (is_string($maskedWindows) && $maskedWindows !== $normalized) {
            return $maskedWindows;
        }

        $maskedUnix = preg_replace('#^/(?:home|Users)/[^/]+/#', '~/', $normalized);

        if (is_string($maskedUnix) && $maskedUnix !== $normalized) {
            return $maskedUnix;
        }

        return $normalized;
    }

    private static function resolveHomeDirectory(): ?string
    {
        $candidates = [
            $_SERVER['USERPROFILE'] ?? null,
            $_SERVER['HOME'] ?? null,
            getenv('USERPROFILE') ?: null,
            getenv('HOME') ?: null,
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return rtrim(str_replace('\\', '/', trim($candidate)), '/');
            }
        }

        return null;
    }
}
