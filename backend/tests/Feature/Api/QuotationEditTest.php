<?php

use App\Models\ConcernCompany;
use App\Models\Customer;
use App\Models\InventoryUnit;
use App\Models\Quotation;
use App\Models\QuotationTerm;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
});

it('updates a quotation the way the edit form sends it', function () {
    $actor = adminUser();
    $customer = Customer::factory()->create(['name' => 'Acme Traders']);
    $otherCustomer = Customer::factory()->create(['name' => 'Other Customer']);
    $company = ConcernCompany::create(['name' => 'Acme Division']);
    $newCompany = ConcernCompany::create(['name' => 'Second Division']);
    $unit = InventoryUnit::factory()->create(['name' => 'Pieces', 'short_name' => 'pcs']);
    $term = QuotationTerm::create(['text' => 'Payment in 30 days', 'sort_order' => 1, 'is_active' => true]);

    $quotation = Quotation::query()->create([
        'customer_id' => $customer->id,
        'concern_company_id' => $company->id,
        'signature_by' => 'MD. Sohel Rana',
        'invoice_number' => 'QTN-EDIT-0001',
        'issue_date' => '2026-12-01',
        'description' => 'Original subject',
        'total_amount' => 100,
        'net_total' => 100,
        'file_path' => 'quotations/old.pdf',
        'created_by' => $actor->id,
    ]);

    $quotation->items()->create([
        'item_name' => 'Old item',
        'qty' => 1,
        'unit_price' => 100,
        'total_amount' => 100,
    ]);

    $this->actingAs($actor, 'sanctum')
        ->post("/api/quotations/{$quotation->id}", [
            '_method' => 'PUT',
            'customer_id' => $otherCustomer->id,
            'concern_company_id' => $newCompany->id,
            'signature_by' => 'E. H Nahid',
            'invoice_number' => 'QTN-EDIT-0001',
            'issue_date' => '2026-12-05',
            'description' => 'Updated subject',
            'notes' => 'Updated notes',
            'discount_amount' => 10,
            'vat_amount' => 5,
            'term_ids' => [$term->id],
            'remove_file' => 1,
            'items' => [
                [
                    'item_name' => 'New item',
                    'description' => 'First line',
                    'unit_id' => $unit->id,
                    'qty' => 2,
                    'unit_price' => 100,
                    'discount' => 0,
                    'vat' => 0,
                ],
                [
                    'item_name' => '',
                    'description' => 'Description only',
                    'unit_id' => '',
                    'qty' => 1,
                    'unit_price' => 50,
                    'discount' => 0,
                    'vat' => 0,
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('data.concern_company_id', $newCompany->id)
        ->assertJsonPath('data.signature_by', 'E. H Nahid')
        ->assertJsonPath('data.invoice_number', 'QTN-EDIT-0001')
        ->assertJsonPath('data.description', 'Updated subject')
        ->assertJsonPath('data.notes', 'Updated notes')
        ->assertJsonPath('data.total_amount', 250)
        ->assertJsonPath('data.discount_amount', 10)
        ->assertJsonPath('data.vat_amount', 5)
        ->assertJsonPath('data.net_total', 245)
        ->assertJsonPath('data.terms.0.id', $term->id)
        ->assertJsonPath('data.items.0.item_name', 'New item')
        ->assertJsonPath('data.items.0.unit_short_name', 'pcs')
        ->assertJsonPath('data.items.1.item_name', null)
        ->assertJsonPath('data.items.1.description', 'Description only')
        ->assertJsonPath('data.file_url', null);

    $quotation->refresh();

    expect($quotation->customer_id)->toBe($customer->id)
        ->and($quotation->items()->count())->toBe(2)
        ->and((int) $quotation->items()->where('item_name', 'New item')->value('unit_id'))->toBe($unit->id)
        ->and($quotation->terms()->pluck('quotation_terms.id')->all())->toBe([$term->id])
        ->and($quotation->file_path)->toBeNull();
});

it('rejects an invalid company and a duplicate invoice number on update', function () {
    $actor = adminUser();
    $customer = Customer::factory()->create();

    $quotation = Quotation::query()->create([
        'customer_id' => $customer->id,
        'invoice_number' => 'QTN-EDIT-0002',
        'issue_date' => '2026-12-01',
        'total_amount' => 100,
        'net_total' => 100,
    ]);

    Quotation::query()->create([
        'customer_id' => $customer->id,
        'invoice_number' => 'QTN-EXISTING',
        'issue_date' => '2026-12-01',
        'total_amount' => 100,
        'net_total' => 100,
    ]);

    $this->actingAs($actor, 'sanctum')
        ->putJson("/api/quotations/{$quotation->id}", [
            'concern_company_id' => 999999,
            'invoice_number' => 'QTN-EXISTING',
        ])
        ->assertStatus(422)
        ->assertJsonStructure(['data' => ['concern_company_id', 'invoice_number']]);
});
