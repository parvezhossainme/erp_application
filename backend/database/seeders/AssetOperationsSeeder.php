<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventoryItemSerial;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Services\AssetService;
use App\Services\EmployeeInventoryService;
use App\Services\InventoryDisposalService;
use App\Services\InventoryTransferService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Store transfers, employee issues and returns, asset assignments and returns,
 * and disposals. Runs after AssetProcurementSeeder so every movement consumes
 * real stock received by a purchase order.
 *
 * Run through AssetDemoSeeder (an admin is authenticated and setup exists).
 */
class AssetOperationsSeeder extends Seeder
{
    public function run(): void
    {
        $itemByCode = ItemName::query()
            ->whereIn('item_code', array_column(AssetSetupSeeder::catalog(), 'code'))
            ->get()
            ->keyBy('item_code');

        $warehouseByCode = InventoryWarehouse::query()
            ->whereIn('warehouse_code', array_column(AssetSetupSeeder::warehouses(), 'code'))
            ->get()
            ->keyBy('warehouse_code');

        $employees = Employee::query()->where('status', 'Active')->orderBy('id')->get();

        if ($itemByCode->isEmpty() || $warehouseByCode->isEmpty() || $employees->isEmpty()) {
            throw new RuntimeException('AssetOperationsSeeder needs setup data, stock and at least one employee.');
        }

        $this->seedTransfers(app(InventoryTransferService::class), $itemByCode, $warehouseByCode);
        $this->seedEmployeeIssues(app(EmployeeInventoryService::class), $itemByCode, $warehouseByCode, $employees);
        $this->seedAssetAssignments(app(AssetService::class), $employees);
        $this->seedDisposals(app(InventoryDisposalService::class), $itemByCode, $warehouseByCode);
    }

    /**
     * @param  Collection<string, ItemName>  $itemByCode
     * @param  Collection<string, InventoryWarehouse>  $warehouseByCode
     */
    private function seedTransfers(
        InventoryTransferService $service,
        $itemByCode,
        $warehouseByCode,
    ): void {
        $definitions = [
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-DHK', 'progress' => 'received', 'days_ago' => 34, 'lines' => [
                ['ACAPR001', 40], ['ACBPN001', 10], ['ASHEL001', 60],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-CTG', 'progress' => 'received', 'days_ago' => 32, 'lines' => [
                ['ASGOG001', 40], ['ASVST001', 40], ['ASHRN001', 10],
            ]],
            ['from' => 'ADEMO-WH-DHK', 'to' => 'ADEMO-WH-GUL', 'progress' => 'received', 'days_ago' => 30, 'lines' => [
                ['ACAPR001', 20], ['ASHEL001', 30],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-GUL', 'progress' => 'in_transit', 'days_ago' => 4, 'lines' => [
                ['ACCLN001', 10], ['ACHWS001', 10],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-AGR', 'progress' => 'in_transit', 'days_ago' => 3, 'lines' => [
                ['AHLAD001', 1], ['ASSHO001', 5],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-UTT', 'progress' => 'approved', 'days_ago' => 2, 'lines' => [
                ['ACAPR001', 15], ['ACGBG001', 10],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-AGR', 'progress' => 'requested', 'days_ago' => 2, 'lines' => [
                ['ACTEA001', 5],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-UTT', 'progress' => 'requested', 'days_ago' => 1, 'lines' => [
                ['ASHEL001', 20], ['ASGOG001', 10],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-GUL', 'progress' => 'cancelled', 'days_ago' => 6, 'lines' => [
                ['ACBPN001', 5], ['ACAPR001', 10],
            ]],
            ['from' => 'ADEMO-WH-CENTRAL', 'to' => 'ADEMO-WH-AGR', 'progress' => 'received', 'days_ago' => 28, 'lines' => [
                ['ACTEA001', 8], ['ACHWS001', 8], ['ACGBG001', 5],
            ]],
        ];

        foreach ($definitions as $index => $definition) {
            $transfer = $service->create([
                'from_warehouse_id' => $warehouseByCode[$definition['from']]->id,
                'to_warehouse_id' => $warehouseByCode[$definition['to']]->id,
                'transfer_date' => now()->subDays($definition['days_ago'])->toDateString(),
                'remarks' => AssetSetupSeeder::MARKER.' Store transfer '.($index + 1),
                'items' => collect($definition['lines'])->map(fn (array $line) => [
                    'item_id' => $itemByCode[$line[0]]->item_id,
                    'quantity' => $line[1],
                ])->all(),
            ]);

            if ($definition['progress'] === 'requested') {
                continue;
            }

            $transfer = $service->approve($transfer);

            if ($definition['progress'] === 'cancelled') {
                $service->cancel($transfer);

                continue;
            }

            if (! in_array($definition['progress'], ['in_transit', 'received'], true)) {
                continue;
            }

            $transfer = $service->dispatch($transfer);

            if ($definition['progress'] === 'received') {
                $service->receive($transfer);
            }
        }
    }

    /**
     * @param  Collection<string, ItemName>  $itemByCode
     * @param  Collection<string, InventoryWarehouse>  $warehouseByCode
     * @param  Collection<int, Employee>  $employees
     */
    private function seedEmployeeIssues(
        EmployeeInventoryService $service,
        $itemByCode,
        $warehouseByCode,
        $employees,
    ): void {
        $definitions = [
            ['warehouse' => 'ADEMO-WH-GUL', 'item' => 'ACAPR001', 'qty' => 5, 'return' => 5],
            ['warehouse' => 'ADEMO-WH-GUL', 'item' => 'ACAPR001', 'qty' => 5, 'return' => 2],
            ['warehouse' => 'ADEMO-WH-GUL', 'item' => 'ACAPR001', 'qty' => 5, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-GUL', 'item' => 'ASHEL001', 'qty' => 10, 'return' => 10],
            ['warehouse' => 'ADEMO-WH-GUL', 'item' => 'ASHEL001', 'qty' => 10, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-DHK', 'item' => 'ACAPR001', 'qty' => 5, 'return' => 5],
            ['warehouse' => 'ADEMO-WH-DHK', 'item' => 'ACBPN001', 'qty' => 4, 'return' => 1],
            ['warehouse' => 'ADEMO-WH-DHK', 'item' => 'ASHEL001', 'qty' => 12, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-CTG', 'item' => 'ASGOG001', 'qty' => 10, 'return' => 10],
            ['warehouse' => 'ADEMO-WH-CTG', 'item' => 'ASVST001', 'qty' => 8, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-CTG', 'item' => 'ASHRN001', 'qty' => 4, 'return' => 2],
            ['warehouse' => 'ADEMO-WH-CTG', 'item' => 'ASGOG001', 'qty' => 8, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-AGR', 'item' => 'ACTEA001', 'qty' => 2, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-AGR', 'item' => 'ACHWS001', 'qty' => 3, 'return' => 0],
            ['warehouse' => 'ADEMO-WH-AGR', 'item' => 'ACGBG001', 'qty' => 2, 'return' => 0],
        ];

        foreach ($definitions as $index => $definition) {
            $warehouse = $warehouseByCode[$definition['warehouse']];

            $issued = $service->issue([
                'warehouse_id' => $warehouse->id,
                'employee_id' => $employees[$index % $employees->count()]->id,
                'item_id' => $itemByCode[$definition['item']]->item_id,
                'quantity' => $definition['qty'],
                'expected_return_date' => $definition['return'] > 0
                    ? now()->addDays(7 + ($index % 5))->toDateString()
                    : null,
                'remarks' => AssetSetupSeeder::MARKER.' Issued for site work',
            ]);

            if ($definition['return'] <= 0) {
                continue;
            }

            $service->return($issued, [
                'quantity' => $definition['return'],
                'destination_warehouse_id' => $warehouse->id,
                'condition' => 'good',
                'reason' => $definition['return'] === $definition['qty'] ? 'Unused stock returned' : 'Partially used stock returned',
                'remarks' => AssetSetupSeeder::MARKER.' Employee stock return',
            ]);
        }
    }

    /**
     * @param  Collection<int, Employee>  $employees
     */
    private function seedAssetAssignments(AssetService $service, $employees): void
    {
        $assets = InventoryAsset::query()
            ->whereHas('serial', fn ($query) => $query
                ->where('status', InventoryAsset::STATUS_IN_STOCK)
                ->whereNotNull('current_warehouse_id'))
            ->orderBy('id')
            ->limit(12)
            ->get();

        $assignments = [];

        foreach ($assets as $index => $asset) {
            $assignments[] = $service->assign($asset, [
                'employee_id' => $employees[$index % $employees->count()]->id,
                'expected_return_date' => now()->addDays(14 + $index)->toDateString(),
                'remarks' => AssetSetupSeeder::MARKER.' Assigned for project use',
            ]);
        }

        $returnConditions = ['good', 'good', 'fair', 'good', 'damaged'];

        foreach (array_slice($assignments, 0, 5) as $index => $assignment) {
            $service->return($assignment, [
                'destination_warehouse_id' => $assignment->warehouse_id,
                'condition' => $returnConditions[$index],
                'reason' => $returnConditions[$index] === 'damaged' ? 'Damaged while in use' : 'Returned after project completion',
                'remarks' => AssetSetupSeeder::MARKER.' Asset custody return',
            ]);
        }
    }

    /**
     * @param  Collection<string, ItemName>  $itemByCode
     * @param  Collection<string, InventoryWarehouse>  $warehouseByCode
     */
    private function seedDisposals(
        InventoryDisposalService $service,
        $itemByCode,
        $warehouseByCode,
    ): void {
        $central = $warehouseByCode['ADEMO-WH-CENTRAL'];

        $definitions = [
            ['status' => 'draft', 'days_ago' => 22, 'reason' => 'Damaged in storage', 'lines' => [['ASHEL001', 5]]],
            ['status' => 'approved', 'days_ago' => 18, 'reason' => 'Obsolete stock', 'lines' => [['ASGOG001', 5]]],
            ['status' => 'disposed', 'days_ago' => 14, 'reason' => 'Water damaged stock', 'lines' => [['ACGBG001', 5]]],
            ['status' => 'draft', 'days_ago' => 10, 'reason' => 'Torn packaging', 'lines' => [['ACAPR001', 5]]],
            ['status' => 'approved', 'days_ago' => 6, 'reason' => 'Expired stock', 'lines' => [['ACCLN001', 5]]],
        ];

        foreach ($definitions as $definition) {
            $disposal = $service->create([
                'warehouse_id' => $central->id,
                'disposal_date' => now()->subDays($definition['days_ago'])->toDateString(),
                'reason' => $definition['reason'],
                'remarks' => AssetSetupSeeder::MARKER.' Stock disposal',
                'items' => collect($definition['lines'])->map(fn (array $line) => [
                    'item_id' => $itemByCode[$line[0]]->item_id,
                    'quantity' => $line[1],
                    'reason' => $definition['reason'],
                ])->all(),
            ]);

            if ($definition['status'] === 'draft') {
                continue;
            }

            $disposal = $service->approve($disposal);

            if ($definition['status'] === 'disposed') {
                $service->dispose($disposal);
            }
        }

        $serial = InventoryItemSerial::query()
            ->where('current_warehouse_id', $central->id)
            ->where('status', InventoryAsset::STATUS_IN_STOCK)
            ->orderBy('id')
            ->first();

        if (! $serial) {
            return;
        }

        $disposal = $service->create([
            'warehouse_id' => $central->id,
            'disposal_date' => now()->subDays(2)->toDateString(),
            'reason' => 'Damaged equipment beyond repair',
            'remarks' => AssetSetupSeeder::MARKER.' Stock disposal',
            'items' => [[
                'item_id' => $serial->item_id,
                'serial_id' => $serial->id,
                'quantity' => 1,
                'reason' => 'Beyond economical repair',
            ]],
        ]);

        $service->approve($disposal);
        $service->dispose($disposal);
    }
}
