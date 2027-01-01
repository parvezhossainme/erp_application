<?php

namespace App\Models;

use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class AccountType extends Model
{
    public const ASSET = 1;

    public const LIABILITY = 2;

    public const OWNER_EQUITY = 3;

    public const REVENUE = 4;

    public const EXPENSE = 5;

    protected $guarded = [];

    protected static function booted(): void
    {
        $invalidate = fn () => CacheVersion::bump(CacheVersion::ACCOUNT_TYPES);

        static::saved($invalidate);
        static::deleted($invalidate);
    }

    /**
     * Every account type in id order, cached until the catalog changes.
     *
     * @return Collection<int, AccountType>
     */
    public static function cached(): Collection
    {
        $rows = Cache::remember(
            CacheVersion::keyFor(CacheVersion::ACCOUNT_TYPES, 'all'),
            now()->addDay(),
            fn () => static::query()->orderBy('id')->get()
                ->map(fn (self $accountType) => $accountType->getAttributes())
                ->all(),
        );

        return static::hydrate($rows);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(ChartOfAccount::class);
    }

    public function increasesOnDebit(): bool
    {
        return $this->normal_balance === 'debit';
    }
}
