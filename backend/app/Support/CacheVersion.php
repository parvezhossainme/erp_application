<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Versioned cache keys. Each cached domain stores a version value that is
 * replaced on every write, so bumping a domain makes all of its entries
 * unreachable without enumerating keys (cache tags are not available on the
 * database store).
 */
final class CacheVersion
{
    public const COMPANY_SETTINGS = 'company-settings';

    public const ACCOUNT_TYPES = 'account-types';

    public const CONCERN_COMPANIES = 'concern-companies';

    public const AUTOMATED_ACCOUNTS = 'automated-accounts';

    public const CHART_OF_ACCOUNTS = 'chart-of-accounts';

    public const LEDGER = 'ledger';

    public const AUTH = 'auth';

    /**
     * The cache key for an entry in a domain at its current version.
     */
    public static function keyFor(string $domain, string $suffix): string
    {
        return "{$domain}:v".self::current($domain).":{$suffix}";
    }

    /**
     * The current version value of a domain, or "1" before anything was cached.
     */
    public static function current(string $domain): string
    {
        return (string) Cache::get(self::versionKey($domain), '1');
    }

    /**
     * Invalidate every cache entry in the domain.
     */
    public static function bump(string $domain): void
    {
        Cache::forever(self::versionKey($domain), (string) Str::uuid());
    }

    private static function versionKey(string $domain): string
    {
        return "cache-version:{$domain}";
    }
}
