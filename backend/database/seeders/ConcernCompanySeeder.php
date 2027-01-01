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
     * The default sub-companies ("Quotation For" options), each with a sample
     * logo so the quotation letterhead can be previewed locally. Keyed by
     * name so re-seeding only inserts missing ones.
     *
     * @var array<int, array{name: string, code: string, email: string, phone: string, address: string, logo: string}>
     */
    public const COMPANIES = [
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
            'email' => 'SNENGINEERINGW@GMAIL.COM',
            'phone' => '01717671536',
            'address' => 'BLUE SEA MARKET, NAUJOR, GAZIPUR',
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

    /**
     * Sub-companies used by the demo quotations and work-order reports. Their
     * codes and contacts match the demo customers in CustomerWorkOrderSeeder,
     * and each has a bundled logo in database/seeders/logos.
     *
     * @var array<int, array{name: string, code: string, email: string, phone: string, address: string, logo: string}>
     */
    public const SAMPLE_COMPANIES = [
        [
            'name' => 'Gulf Engineering Works',
            'code' => 'GEW',
            'email' => 'contact@gulfeng.com',
            'phone' => '+971501234003',
            'address' => 'Sheikh Zayed Road, Dubai, UAE',
            'logo' => 'gulf-engineering.svg',
        ],
        [
            'name' => 'Saudi Build Solutions LLC',
            'code' => 'SBS',
            'email' => 'accounts44@saudibuild.sa',
            'phone' => '+966501234002',
            'address' => 'Al Olaya District, Riyadh 12611, Saudi Arabia',
            'logo' => 'saudi-build-solutions.svg',
        ],
        [
            'name' => 'Al Noor Trading Co.',
            'code' => 'ANT',
            'email' => 'info@alnoor-trading.com',
            'phone' => '+966501234001',
            'address' => 'King Fahad Road, Riyadh 12211, Saudi Arabia',
            'logo' => 'al-noor-trading.svg',
        ],
    ];

    public function run(): void
    {
        foreach (self::COMPANIES as $index => $row) {
            $this->seedCompany($row, $index + 1);
        }
    }

    /**
     * The seeded definition for a company name, from the defaults or the demo
     * sample companies.
     *
     * @return array{name: string, code: string, email: string, phone: string, address: string, logo: string}|null
     */
    public static function definition(string $name): ?array
    {
        return collect([...self::COMPANIES, ...self::SAMPLE_COMPANIES])
            ->firstWhere('name', $name);
    }

    /**
     * Ensure a concern company exists with its complete seeded data. A
     * soft-deleted company with the same name is restored so quotations that
     * already reference it keep resolving, and only empty columns are filled
     * so values the user already set are never overwritten.
     *
     * @param  array{name: string, code: string, email: string, phone: string, address: string, logo: string}  $row
     */
    public function seedCompany(array $row, ?int $sortOrder = null): ConcernCompany
    {
        $mainCompany = CompanySetting::query()->oldest('id')->first()
            ?? CompanySetting::create([]);

        $logoPath = $this->publishLogo($row['logo']);

        $company = ConcernCompany::withTrashed()
            ->where('name', $row['name'])
            ->first();

        if (! $company) {
            return ConcernCompany::create([
                'company_setting_id' => $mainCompany->id,
                'name' => $row['name'],
                'code' => $row['code'],
                'email' => $row['email'],
                'phone' => $row['phone'],
                'address' => $row['address'],
                'signature_by' => self::DEFAULT_SIGNERS,
                'logo' => $logoPath,
                'sort_order' => $sortOrder ?? $this->nextSortOrder(),
                'is_active' => true,
            ]);
        }

        if ($company->trashed()) {
            $company->restore();
        }

        $company->fill(array_filter([
            'company_setting_id' => $company->company_setting_id ?: $mainCompany->id,
            'code' => $company->code ?: $row['code'],
            'email' => $company->email ?: $row['email'],
            'phone' => $company->phone ?: $row['phone'],
            'address' => $company->address ?: $row['address'],
            'logo' => $this->existingLogo($company->logo) ?? $logoPath,
            'signature_by' => empty($company->signature_by) ? self::DEFAULT_SIGNERS : $company->signature_by,
            'sort_order' => $company->sort_order ?: ($sortOrder ?? $this->nextSortOrder()),
        ], fn ($value) => $value !== null));

        if ($company->isDirty()) {
            $company->save();
        }

        return $company;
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
            return app(self::class)->seedCompany(self::COMPANIES[0], 1);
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

    private function nextSortOrder(): int
    {
        return (int) ConcernCompany::withTrashed()->max('sort_order') + 1;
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
