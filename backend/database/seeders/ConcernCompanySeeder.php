<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use App\Models\ConcernCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class ConcernCompanySeeder extends Seeder
{
    /**
     * The default people who can sign a quotation for each sub-company.
     *
     * @var array<int, string>
     */
    public const DEFAULT_SIGNERS = ['MD. Ehsanul Haque Dewan', 'MD. Sohel Rana'];

    /**
     * The sub-companies ("Quotation For" options), each with a sample logo so
     * the quotation letterhead can be previewed locally. Keyed by name so
     * re-seeding only inserts missing ones.
     *
     * @var array<int, array{name: string, code: string, email: string, phone: string, address: string, logo: string}>
     */
    protected array $companies = [
        [
            'name' => 'Innovative Engineering',
            'code' => 'IE',
            'email' => 'info@innovativeengineering.com',
            'phone' => '01711000001',
            'address' => 'Blue Sea Market, Naujor, Gazipur',
            'logo' => 'innovative-engineering.png',
        ],
        [
            'name' => 'Green Traders',
            'code' => 'GT',
            'email' => 'info@greentraders.com',
            'phone' => '01711000002',
            'address' => 'Uttara, Dhaka, Bangladesh',
            'logo' => 'green-traders.png',
        ],
        [
            'name' => 'SN Engineering Works',
            'code' => 'SNE',
            'email' => 'info@snengineering.com',
            'phone' => '01711000003',
            'address' => 'Joydevpur, Gazipur, Dhaka',
            'logo' => 'sn-engineering.png',
        ],
        [
            'name' => 'Biswas Engineering Works',
            'code' => 'BEW',
            'email' => 'info@biswasengineering.com',
            'phone' => '01711000004',
            'address' => 'Dhaka, Bangladesh',
            'logo' => 'biswas-engineering.png',
        ],
        [
            'name' => 'NN Engineering',
            'code' => 'NIS',
            'email' => 'info@nnengineering.com',
            'phone' => '01711000005',
            'address' => 'Tongi, Gazipur, Dhaka',
            'logo' => 'nn-engineering.png',
        ],
    ];

    public function run(): void
    {
        $mainCompany = CompanySetting::query()->oldest('id')->first()
            ?? CompanySetting::create([]);

        foreach ($this->companies as $index => $row) {
            $logoPath = $this->publishLogo($row['logo']);

            $company = ConcernCompany::query()->firstOrCreate(
                ['name' => $row['name']],
                [
                    'company_setting_id' => $mainCompany->id,
                    'code' => $row['code'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'address' => $row['address'],
                    'signature_by' => self::DEFAULT_SIGNERS,
                    'logo' => $logoPath,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );

            // Backfill the sample logo (and missing contacts) on rows seeded before
            // logos existed, without overwriting logos the user uploaded.
            if (! $company->wasRecentlyCreated) {
                $company->fill(array_filter([
                    'logo' => $this->existingLogo($company->logo) ?? $logoPath,
                    'email' => $company->email ?: $row['email'],
                    'phone' => $company->phone ?: $row['phone'],
                    'address' => $company->address ?: $row['address'],
                    'signature_by' => empty($company->signature_by) ? self::DEFAULT_SIGNERS : $company->signature_by,
                ], fn ($value) => $value !== null));

                if ($company->isDirty()) {
                    $company->save();
                }
            }
        }
    }

    /**
     * The first active concern company, creating a default one when none
     * exists yet, so demo quotations and work orders always have a
     * "Quotation For" company with signers configured.
     */
    public static function defaultCompany(): ConcernCompany
    {
        $company = ConcernCompany::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first()
            ?? ConcernCompany::query()->orderBy('sort_order')->orderBy('id')->first();

        if (! $company) {
            $company = ConcernCompany::query()->create([
                'company_setting_id' => CompanySetting::query()->oldest('id')->value('id')
                    ?? CompanySetting::create([])->id,
                'name' => 'Innovative Engineering',
                'is_active' => true,
                'signature_by' => self::DEFAULT_SIGNERS,
                'sort_order' => 1,
            ]);
        }

        if (empty($company->signature_by)) {
            $company->signature_by = self::DEFAULT_SIGNERS;
            $company->save();
        }

        return $company;
    }

    /**
     * The first configured signer of a concern company.
     */
    public static function defaultSigner(ConcernCompany $company): string
    {
        $signer = collect($company->signature_by ?? [])->first(fn ($name) => filled($name));

        return $signer ?? self::DEFAULT_SIGNERS[0];
    }

    /**
     * The stored logo path, or null when its file no longer exists on the disk
     * (e.g. a path left behind by a deleted upload or an older seeder).
     */
    private function existingLogo(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $disk = Storage::disk(config('filesystems.uploads.public_disk', 'public'));

        return $disk->exists($path) ? $path : null;
    }

    /**
     * Copy a bundled sample logo onto the public disk (once) and return its path.
     */
    private function publishLogo(string $file): ?string
    {
        $source = database_path("seeders/logos/{$file}");
        if (! is_file($source)) {
            return null;
        }

        $target = "concern-companies/{$file}";
        $disk = Storage::disk(config('filesystems.uploads.public_disk', 'public'));

        if (! $disk->exists($target)) {
            $disk->put($target, file_get_contents($source));
        }

        return $target;
    }
}
