<?php

use App\Models\ConcernCompany;
use App\Models\Customer;
use App\Models\Quotation;
use App\Models\User;
use Database\Seeders\ItemUnitSeeder;
use Database\Seeders\QuotationSampleSeeder;
use Database\Seeders\QuotationTermSeeder;

it('seeds self-contained sample quotations idempotently', function () {
    User::factory()->create();

    $this->seed([ItemUnitSeeder::class, QuotationTermSeeder::class]);
    $this->seed(QuotationSampleSeeder::class);
    $this->seed(QuotationSampleSeeder::class);

    $numbers = ['AKJQ-2629', 'GEW-DEMO-2612-101', 'SBS-DEMO-2612-102', 'ANT-DEMO-2612-103'];

    expect(Quotation::query()->whereIn('invoice_number', $numbers)->count())->toBe(4)
        ->and(Quotation::query()->count())->toBe(4)
        ->and(Customer::query()->whereIn('name', ['Gulf Star Builders', 'Desert Rose Construction', 'Crescent Engineering'])->count())->toBe(3)
        ->and(ConcernCompany::query()->whereIn('name', ['Gulf Engineering Works', 'Saudi Build Solutions LLC', 'Al Noor Trading Co.'])->count())->toBe(3);

    $quotation = Quotation::query()->where('invoice_number', 'GEW-DEMO-2612-101')->firstOrFail();

    $concernCompany = ConcernCompany::query()->find($quotation->concern_company_id);

    expect($quotation->items()->count())->toBe(3)
        ->and($quotation->terms()->count())->toBe(3)
        ->and($quotation->signature_by)->not->toBeEmpty()
        ->and($concernCompany)->not->toBeNull()
        ->and($concernCompany->signature_by)->not->toBeEmpty();

    $sampleCompanies = ConcernCompany::query()
        ->whereIn('name', ['Gulf Engineering Works', 'Saudi Build Solutions LLC', 'Al Noor Trading Co.'])
        ->get();

    expect($sampleCompanies)->toHaveCount(3);

    foreach ($sampleCompanies as $company) {
        expect($company->code)->not->toBeEmpty()
            ->and($company->email)->not->toBeEmpty()
            ->and($company->phone)->not->toBeEmpty()
            ->and($company->address)->not->toBeEmpty()
            ->and($company->logo)->not->toBeEmpty()
            ->and($company->company_setting_id)->not->toBeNull()
            ->and($company->sort_order)->toBeGreaterThan(0);
    }

    $snCompany = ConcernCompany::query()->where('name', 'SN Engineering Works')->firstOrFail();

    expect($snCompany->code)->toBe('SNE')
        ->and($snCompany->logo)->not->toBeEmpty()
        ->and($snCompany->company_setting_id)->not->toBeNull()
        ->and(ConcernCompany::query()->where('name', 'SN ENGINEERING WORKS')->exists())->toBeFalse();

    $quotation->update(['signature_by' => null, 'concern_company_id' => null]);
    $this->seed(QuotationSampleSeeder::class);

    expect($quotation->refresh()->signature_by)->not->toBeEmpty()
        ->and($quotation->concern_company_id)->not->toBeNull();
});

it('restores a soft-deleted sample company and keeps quotations pointing at it', function () {
    User::factory()->create();

    $this->seed([ItemUnitSeeder::class, QuotationTermSeeder::class]);
    $this->seed(QuotationSampleSeeder::class);

    $quotation = Quotation::query()->where('invoice_number', 'GEW-DEMO-2612-101')->firstOrFail();
    $company = ConcernCompany::query()->findOrFail($quotation->concern_company_id);

    $company->delete();
    $this->seed(QuotationSampleSeeder::class);

    $restored = ConcernCompany::withTrashed()->findOrFail($company->id);

    expect($restored->trashed())->toBeFalse()
        ->and($restored->code)->toBe('GEW')
        ->and($restored->logo)->not->toBeEmpty()
        ->and($quotation->fresh()->concern_company_id)->toBe($company->id);
});
