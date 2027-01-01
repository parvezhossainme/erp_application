<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Support\CacheVersion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class CompanySettingService
{
    public function __construct(private readonly FileStorageService $fileStorage) {}

    /**
     * The single settings row, cached until the row is saved or deleted.
     */
    public function current(): CompanySetting
    {
        $rows = Cache::remember(
            CacheVersion::keyFor(CacheVersion::COMPANY_SETTINGS, 'current'),
            now()->addDay(),
            fn () => CompanySetting::query()->oldest('id')->limit(1)->get()
                ->map(fn (CompanySetting $setting) => $setting->getAttributes())
                ->all(),
        );

        return CompanySetting::hydrate($rows)->first() ?? new CompanySetting;
    }

    /**
     * @param  array{company_name: string, email?: ?string, phone?: ?string, address?: ?string, logo?: ?UploadedFile, remove_logo?: bool}  $data
     */
    public function update(array $data): CompanySetting
    {
        $setting = CompanySetting::current();

        $setting->fill([
            ...Arr::only($data, ['company_name', 'email', 'phone', 'address']),
            'updated_by' => Auth::id(),
        ]);

        $setting->logo = $this->fileStorage->replace($setting->logo, $data['logo'] ?? null, $data['remove_logo'] ?? false, 'company');

        $setting->save();

        return $setting;
    }
}
