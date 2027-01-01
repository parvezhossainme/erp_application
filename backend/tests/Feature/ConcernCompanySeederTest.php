<?php

use App\Models\ConcernCompany;
use Database\Seeders\ConcernCompanySeeder;

it('seeds the default concern companies with every column filled', function () {
    $this->seed(ConcernCompanySeeder::class);

    expect(ConcernCompany::query()->count())->toBe(count(ConcernCompanySeeder::COMPANIES));

    foreach (ConcernCompanySeeder::COMPANIES as $definition) {
        $company = ConcernCompany::query()->where('name', $definition['name'])->firstOrFail();

        expect($company->code)->toBe($definition['code'])
            ->and($company->email)->toBe($definition['email'])
            ->and($company->phone)->toBe($definition['phone'])
            ->and($company->address)->toBe($definition['address'])
            ->and($company->logo)->not->toBeEmpty()
            ->and($company->company_setting_id)->not->toBeNull()
            ->and($company->sort_order)->toBeGreaterThan(0)
            ->and($company->signature_by)->toBe(ConcernCompanySeeder::DEFAULT_SIGNERS);
    }
});

it('backfills missing columns on re-seed without overwriting existing values', function () {
    $company = ConcernCompany::query()->create([
        'name' => 'Innovative Engineering',
        'email' => 'custom@example.com',
        'is_active' => true,
    ]);

    $this->seed(ConcernCompanySeeder::class);

    $company->refresh();

    expect($company->code)->toBe('IE')
        ->and($company->email)->toBe('custom@example.com')
        ->and($company->phone)->toBe('01711000001')
        ->and($company->address)->toBe('Blue Sea Market, Naujor, Gazipur')
        ->and($company->logo)->not->toBeEmpty()
        ->and($company->company_setting_id)->not->toBeNull()
        ->and($company->sort_order)->toBe(1)
        ->and($company->signature_by)->toBe(ConcernCompanySeeder::DEFAULT_SIGNERS);
});

it('restores a soft-deleted default company on re-seed', function () {
    $this->seed(ConcernCompanySeeder::class);
    $company = ConcernCompany::query()->where('name', 'Green Traders')->firstOrFail();

    $company->delete();
    $this->seed(ConcernCompanySeeder::class);

    expect(ConcernCompany::withTrashed()->findOrFail($company->id)->trashed())->toBeFalse()
        ->and(ConcernCompany::query()->where('name', 'Green Traders')->count())->toBe(1);
});
