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

    $quotation->update(['signature_by' => null, 'concern_company_id' => null]);
    $this->seed(QuotationSampleSeeder::class);

    expect($quotation->refresh()->signature_by)->not->toBeEmpty()
        ->and($quotation->concern_company_id)->not->toBeNull();
});
