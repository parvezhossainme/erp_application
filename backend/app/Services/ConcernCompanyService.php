<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\ConcernCompany;
use App\Support\CacheVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class ConcernCompanyService
{
    public function __construct(private readonly FileStorageService $fileStorage) {}

    /**
     * The main company's id, creating the single settings row if it does not
     * exist yet so every sub-company is always linked to a main company.
     */
    public function mainCompanyId(): int
    {
        $company = CompanySetting::query()->oldest('id')->first()
            ?? CompanySetting::create([]);

        return $company->id;
    }

    /**
     * Every sub-company, ordered for display. `activeOnly` limits the list to
     * the ones a quotation may be issued for.
     */
    public function all(bool $activeOnly = false): Collection
    {
        $rows = Cache::remember(
            CacheVersion::keyFor(CacheVersion::CONCERN_COMPANIES, $activeOnly ? 'active' : 'all'),
            now()->addDay(),
            fn () => ConcernCompany::query()
                ->when($activeOnly, fn ($query) => $query->where('is_active', true))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get()
                ->map(fn (ConcernCompany $company) => $company->getAttributes())
                ->all(),
        );

        return ConcernCompany::hydrate($rows);
    }

    /**
     * @param  array{name: string, code?: ?string, email?: ?string, phone?: ?string, address?: ?string, signature_by?: ?array<int, string>, logo?: ?UploadedFile, sort_order?: ?int, is_active?: ?bool}  $data
     */
    public function create(array $data): ConcernCompany
    {
        return ConcernCompany::create([
            ...Arr::except($data, ['logo', 'signature_by']),
            'signature_by' => $this->cleanSigners($data['signature_by'] ?? null),
            'logo' => $this->fileStorage->replace(null, $data['logo'] ?? null, false, 'concern-companies'),
            'company_setting_id' => $this->mainCompanyId(),
            'sort_order' => $data['sort_order'] ?? $this->nextSortOrder(),
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ConcernCompany $concernCompany, array $data): ConcernCompany
    {
        $concernCompany->fill(Arr::except($data, ['logo', 'remove_logo', 'signature_by']));

        if (array_key_exists('signature_by', $data)) {
            $concernCompany->signature_by = $this->cleanSigners($data['signature_by']);
        }

        $concernCompany->logo = $this->fileStorage->replace(
            $concernCompany->logo,
            $data['logo'] ?? null,
            (bool) ($data['remove_logo'] ?? false),
            'concern-companies',
        );

        $concernCompany->save();

        return $concernCompany;
    }

    /**
     * Soft-delete a sub-company so quotations already issued for it keep
     * resolving its name.
     */
    public function delete(ConcernCompany $concernCompany): void
    {
        $concernCompany->delete();
    }

    private function nextSortOrder(): int
    {
        return (int) ConcernCompany::query()->max('sort_order') + 1;
    }

    /**
     * Trim the signer names and drop the blank entries.
     *
     * @param  array<int, mixed>|null  $signers
     * @return array<int, string>
     */
    private function cleanSigners(?array $signers): array
    {
        return collect($signers ?? [])
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn (string $name) => $name !== '')
            ->values()
            ->all();
    }
}
