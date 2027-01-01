<?php

use App\Models\Quotation;
use App\Models\WorkOrder;
use Database\Seeders\WorkOrderQuotationDemoSeeder;

it('seeds repeatable sample quotations linked to work orders', function () {
    $this->seed(WorkOrderQuotationDemoSeeder::class);
    $this->seed(WorkOrderQuotationDemoSeeder::class);

    expect(Quotation::query()->whereIn('invoice_number', ['DEMO-Q-001', 'DEMO-Q-002', 'DEMO-Q-003'])->count())->toBe(3)
        ->and(WorkOrder::query()->whereIn('work_order_no', ['DEMO-WO-001', 'DEMO-WO-002', 'DEMO-WO-003'])->count())->toBe(3);

    $workOrder = WorkOrder::query()->where('work_order_no', 'DEMO-WO-001')->firstOrFail();
    $quotation = Quotation::query()->where('invoice_number', 'DEMO-Q-001')->firstOrFail();

    expect($workOrder->quotation_id)->toBe($quotation->id)
        ->and($workOrder->concern_company_id)->toBe($quotation->concern_company_id)
        ->and($quotation->concern_company_id)->not->toBeNull()
        ->and($quotation->signature_by)->not->toBeEmpty()
        ->and($quotation->items()->count())->toBe(1);

    $quotation->update(['signature_by' => null, 'concern_company_id' => null]);
    $workOrder->update(['concern_company_id' => null]);
    $this->seed(WorkOrderQuotationDemoSeeder::class);

    expect($quotation->refresh()->signature_by)->not->toBeEmpty()
        ->and($quotation->concern_company_id)->not->toBeNull()
        ->and($workOrder->refresh()->concern_company_id)->toBe($quotation->concern_company_id);
});
