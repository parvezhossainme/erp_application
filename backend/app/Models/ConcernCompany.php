<?php

namespace App\Models;

use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ConcernCompany extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'company_setting_id',
        'name',
        'code',
        'email',
        'phone',
        'address',
        'signature_by',
        'logo',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'signature_by' => 'array',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $invalidate = fn () => CacheVersion::bump(CacheVersion::CONCERN_COMPANIES);

        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }

    /**
     * The main company this sub-company belongs to.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(CompanySetting::class, 'company_setting_id');
    }

    /**
     * Quotations issued for this sub-company.
     */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class, 'concern_company_id');
    }
}
