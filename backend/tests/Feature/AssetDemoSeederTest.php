<?php

use App\Models\EmployeeInventory;
use App\Models\InventoryAsset;
use App\Models\InventoryDisposal;
use App\Models\InventoryItemSerial;
use App\Models\InventoryStock;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\ItemCategory;
use App\Models\ItemName;
use App\Models\ItemSubCategory;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use Database\Seeders\AssetDemoSeeder;
use Database\Seeders\AssetSetupSeeder;
use Illuminate\Support\Facades\DB;

it('seeds every asset screen with consistent stock and can be run twice', function () {
    adminUser();

    $this->seed(AssetDemoSeeder::class);

    $counts = [
        'categories' => ItemCategory::count(),
        'sub_categories' => ItemSubCategory::count(),
        'items' => ItemName::count(),
        'warehouses' => InventoryWarehouse::count(),
        'material_requests' => MaterialRequest::count(),
        'purchase_orders' => PurchaseOrder::count(),
        'transfers' => InventoryTransfer::count(),
        'employee_issues' => EmployeeInventory::count(),
        'assets' => InventoryAsset::count(),
        'disposals' => InventoryDisposal::count(),
        'stocks' => InventoryStock::count(),
    ];

    $this->seed(AssetDemoSeeder::class);

    expect([
        'categories' => ItemCategory::count(),
        'sub_categories' => ItemSubCategory::count(),
        'items' => ItemName::count(),
        'warehouses' => InventoryWarehouse::count(),
        'material_requests' => MaterialRequest::count(),
        'purchase_orders' => PurchaseOrder::count(),
        'transfers' => InventoryTransfer::count(),
        'employee_issues' => EmployeeInventory::count(),
        'assets' => InventoryAsset::count(),
        'disposals' => InventoryDisposal::count(),
        'stocks' => InventoryStock::count(),
    ])->toBe($counts);

    expect($counts['categories'])->toBe(9)
        ->and($counts['items'])->toBe(count(AssetSetupSeeder::catalog()))
        ->and($counts['warehouses'])->toBe(6)
        ->and($counts['material_requests'])->toBe(20)
        ->and($counts['purchase_orders'])->toBe(15)
        ->and($counts['transfers'])->toBe(10)
        ->and($counts['employee_issues'])->toBe(15)
        ->and($counts['assets'])->toBe(39)
        ->and($counts['disposals'])->toBe(6)
        ->and($counts['stocks'])->toBeGreaterThan(0);

    expect(MaterialRequest::query()->distinct()->pluck('status')->all())
        ->toContain(...MaterialRequest::STATUSES);
    expect(PurchaseOrder::query()->distinct()->pluck('status')->all())
        ->toContain(...PurchaseOrder::STATUSES);
    expect(InventoryTransfer::query()->distinct()->pluck('status')->all())
        ->toContain(...InventoryTransfer::STATUSES);
    expect(InventoryDisposal::query()->distinct()->pluck('status')->all())
        ->toContain(...InventoryDisposal::STATUSES);
    expect(InventoryItemSerial::query()->distinct()->pluck('status')->all())
        ->toContain(...InventoryAsset::STATUSES);

    expect(EmployeeInventory::query()->inStatus(EmployeeInventory::STATUS_ISSUED)->exists())->toBeTrue()
        ->and(EmployeeInventory::query()->inStatus(EmployeeInventory::STATUS_RETURNED)->exists())->toBeTrue();

    expect(InventoryItemSerial::query()
        ->whereHas('item', fn ($query) => $query->where('itype_id', ItemName::TYPE_ASSET))
        ->whereDoesntHave('asset')
        ->count())->toBe(0);

    $movements = [];

    foreach (InventoryTransaction::query()->get() as $transaction) {
        $quantity = (float) $transaction->quantity;

        if (in_array($transaction->transaction_type, [
            InventoryTransaction::TYPE_PURCHASE,
            InventoryTransaction::TYPE_TRANSFER_IN,
            InventoryTransaction::TYPE_EMPLOYEE_RETURN,
        ], true)) {
            $movements[$transaction->to_warehouse_id][$transaction->item_id] =
                ($movements[$transaction->to_warehouse_id][$transaction->item_id] ?? 0) + $quantity;
        }

        if (in_array($transaction->transaction_type, [
            InventoryTransaction::TYPE_TRANSFER_OUT,
            InventoryTransaction::TYPE_EMPLOYEE_ISSUE,
            InventoryTransaction::TYPE_DISPOSAL,
        ], true)) {
            $movements[$transaction->from_warehouse_id][$transaction->item_id] =
                ($movements[$transaction->from_warehouse_id][$transaction->item_id] ?? 0) - $quantity;
        }
    }

    $mismatches = [];

    foreach (InventoryStock::query()->with(['warehouse', 'item'])->get() as $stock) {
        $expected = round($movements[$stock->warehouse_id][$stock->item_id] ?? 0, 3);

        expect($stock->availableQuantity())->toBeGreaterThanOrEqual(0);

        if ((float) $stock->quantity !== $expected) {
            $mismatches[] = [
                'warehouse' => $stock->warehouse->warehouse_code,
                'item' => $stock->item->item_code,
                'stock' => (float) $stock->quantity,
                'ledger' => $expected,
            ];
        }
    }

    expect($mismatches)->toBe([]);
});

it('reuses legacy unit codes when Square Feet is already seeded as SFT', function () {
    adminUser();

    $legacyUnits = [
        ['Box', 'BOX'],
        ['Cube Meter', 'CBM'],
        ['job', 'JOB'],
        ['Kilogram', 'KG'],
        ['Lam Sam', 'LS'],
        ['Metter', 'MTR'],
        ['Piece', 'PCS'],
        ['Running Feet', 'RFT'],
        ['SET', 'SET'],
        ['Square Feet', 'SFT'],
        ['Square Meter', 'SQM'],
        ['TON', 'TON'],
    ];

    DB::table('inventory_units')->insert(collect($legacyUnits)->map(fn (array $unit) => [
        'name' => $unit[0],
        'short_name' => $unit[1],
        'status' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ])->all());

    $this->seed(AssetDemoSeeder::class);

    $tile = ItemName::query()->where('item_code', 'AMTIL001')->with('unit')->first();

    expect(ItemName::count())->toBe(count(AssetSetupSeeder::catalog()))
        ->and($tile)->not->toBeNull()
        ->and($tile->unit->short_name)->toBe('SFT')
        ->and(InventoryUnit::query()->where('short_name', 'sqft')->exists())->toBeFalse()
        ->and(InventoryUnit::query()->where('name', 'Square Feet')->count())->toBe(1);
});
