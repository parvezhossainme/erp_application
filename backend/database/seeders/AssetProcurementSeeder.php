<?php

namespace Database\Seeders;

use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\MaterialRequest;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\MaterialRequestService;
use App\Services\PurchaseOrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Material requests, purchase orders and goods receipts for the Asset module.
 *
 * Everything goes through MaterialRequestService and PurchaseOrderService, so
 * receiving an order is what fills inventory_stocks, registers serial numbers
 * and creates Asset Register entries.
 *
 * Run through AssetDemoSeeder (an admin is authenticated and setup exists).
 */
class AssetProcurementSeeder extends Seeder
{
    private int $serialCounter = 0;

    private int $assetTagCounter = 0;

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

        $suppliers = Supplier::query()->orderBy('id')->get();

        if ($itemByCode->isEmpty() || $warehouseByCode->isEmpty() || $suppliers->isEmpty()) {
            throw new RuntimeException('AssetProcurementSeeder needs the demo setup data and at least one supplier.');
        }

        $materialRequestService = app(MaterialRequestService::class);
        $purchaseOrderService = app(PurchaseOrderService::class);

        $requests = $this->seedMaterialRequests($materialRequestService, $itemByCode, $warehouseByCode);
        $this->seedPurchaseOrders($purchaseOrderService, $itemByCode, $warehouseByCode, $suppliers, $requests);
    }

    /**
     * @param  Collection<string, ItemName>  $itemByCode
     * @param  Collection<string, InventoryWarehouse>  $warehouseByCode
     * @return Collection<int, MaterialRequest>
     */
    private function seedMaterialRequests(
        MaterialRequestService $service,
        $itemByCode,
        $warehouseByCode,
    ): Collection {
        $definitions = [
            ['warehouse' => 'ADEMO-WH-GUL', 'priority' => 'high', 'lines' => [['ASHEL001', 30], ['ASGOG001', 20]]],
            ['warehouse' => 'ADEMO-WH-AGR', 'priority' => 'normal', 'lines' => [['AMCEM001', 50], ['AMREB001', 100]]],
            ['warehouse' => 'ADEMO-WH-DHK', 'priority' => 'urgent', 'lines' => [['ACAPR001', 20], ['ACTNR001', 2]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'low', 'lines' => [['ACBPN001', 5], ['ACCUP001', 10]]],
            ['warehouse' => 'ADEMO-WH-GUL', 'priority' => 'normal', 'lines' => [['AODSK001', 1], ['AOCHR001', 4]]],
            ['warehouse' => 'ADEMO-WH-AGR', 'priority' => 'high', 'lines' => [['AEGEN001', 1]]],
            ['warehouse' => 'ADEMO-WH-DHK', 'priority' => 'normal', 'lines' => [['ADPRJ001', 1], ['ADRTR001', 2]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'high', 'lines' => [['AOCHR001', 2], ['AOVCHR01', 4], ['ACAPR001', 20]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'urgent', 'lines' => [['ADLAP001', 4], ['ASSHO001', 20]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'normal', 'lines' => [['ADRTR001', 2], ['AESAC001', 1]]],
            ['warehouse' => 'ADEMO-WH-GUL', 'priority' => 'normal', 'lines' => [['AMCEM001', 100], ['AMSND001', 50]]],
            ['warehouse' => 'ADEMO-WH-DHK', 'priority' => 'high', 'lines' => [['ASHEL001', 50], ['ASVST001', 30]]],
            ['warehouse' => 'ADEMO-WH-AGR', 'priority' => 'low', 'lines' => [['ACCLN001', 10], ['ACGBG001', 10]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'normal', 'lines' => [['ADLAP001', 2], ['ADPRI001', 1]]],
            ['warehouse' => 'ADEMO-WH-GUL', 'priority' => 'urgent', 'lines' => [['ASHRN001', 10], ['ASGOG001', 30]]],
            ['warehouse' => 'ADEMO-WH-CTG', 'priority' => 'normal', 'lines' => [['ACBPN001', 10], ['ACAPR001', 30]]],
            ['warehouse' => 'ADEMO-WH-AGR', 'priority' => 'high', 'lines' => [['AMPVC001', 100], ['AMTAP001', 5]]],
            ['warehouse' => 'ADEMO-WH-DHK', 'priority' => 'low', 'lines' => [['ACTEA001', 5], ['ACCAF001', 3]]],
            ['warehouse' => 'ADEMO-WH-CENTRAL', 'priority' => 'normal', 'lines' => [['ASFEX001', 2], ['ASFSD001', 5]]],
            ['warehouse' => 'ADEMO-WH-UTT', 'priority' => 'normal', 'lines' => [['AHLAD001', 1], ['AHLAD002', 1]]],
        ];

        $requests = collect();

        foreach ($definitions as $index => $definition) {
            $requestDate = now()->subDays(120 - ($index * 3))->toDateString();

            $request = $service->create([
                'warehouse_id' => $warehouseByCode[$definition['warehouse']]->id,
                'request_date' => $requestDate,
                'required_date' => CarbonImmutable::parse($requestDate)->addDays(10)->toDateString(),
                'priority' => $definition['priority'],
                'remarks' => AssetSetupSeeder::MARKER.' Site material request',
                'items' => collect($definition['lines'])->map(fn (array $line) => [
                    'item_id' => $itemByCode[$line[0]]->item_id,
                    'requested_qty' => $line[1],
                ])->all(),
            ]);

            $approvedLines = $request->items->map(fn ($line) => [
                'id' => $line->id,
                'approved_qty' => (float) $line->requested_qty,
            ])->all();

            if (in_array($index, [4, 5], true)) {
                $service->reject($request, AssetSetupSeeder::MARKER.' Duplicate requirement already covered by stock');
            } elseif ($index === 6) {
                $request = $service->approve($request, $approvedLines);
                $service->cancel($request, AssetSetupSeeder::MARKER.' Work scope changed before purchasing');
            } elseif ($index >= 7) {
                $service->approve($request, $approvedLines);
            }

            $requests->push($request);
        }

        return $requests;
    }

    /**
     * @param  Collection<string, ItemName>  $itemByCode
     * @param  Collection<string, InventoryWarehouse>  $warehouseByCode
     * @param  Collection<int, Supplier>  $suppliers
     * @param  Collection<int, MaterialRequest>  $requests
     */
    private function seedPurchaseOrders(
        PurchaseOrderService $service,
        $itemByCode,
        $warehouseByCode,
        $suppliers,
        $requests,
    ): void {
        $priceByCode = collect(AssetSetupSeeder::catalog())->pluck('price', 'code');

        $orders = [
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'submitted', 'days_ago' => 12, 'lines' => [
                ['ADLAP001', 4], ['ACAPR001', 50],
            ]],
            ['supplier' => 2, 'warehouse' => 'ADEMO-WH-DHK', 'status' => 'submitted', 'days_ago' => 10, 'lines' => [
                ['ASHEL001', 100], ['ASGOG001', 50], ['ASFEX001', 3],
            ]],
            ['supplier' => 3, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'submitted', 'days_ago' => 8, 'lines' => [
                ['AMCEM001', 200], ['AMREB001', 500],
            ]],
            ['supplier' => 1, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'approved', 'days_ago' => 14, 'lines' => [
                ['AODSK001', 2], ['AOCHR001', 4],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'approved', 'days_ago' => 13, 'lines' => [
                ['ADPRJ001', 2], ['ADRTR001', 3],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'cancelled', 'days_ago' => 25, 'lines' => [
                ['AESAC001', 1], ['AEGEN001', 1],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'partial', 'days_ago' => 70, 'receive_days' => 7, 'lines' => [
                ['ADLAP001', 4, 3], ['AOCHR001', 4, 2], ['ACAPR001', 40, 30], ['ASHEL001', 60, 40], ['AMCEM001', 100, 60],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'partial', 'days_ago' => 65, 'receive_days' => 7, 'lines' => [
                ['ADDSK001', 3, 2], ['APDRL001', 3, 2], ['AHTKS001', 2, 1], ['ASSHO001', 20, 10], ['AMPUT001', 30, 20],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 60, 'receive_days' => 6, 'lines' => [
                ['ADTAB001', 2], ['ADSCN001', 1], ['ADPRJ001', 2], ['AHLAD002', 2], ['AMMUL001', 3],
            ]],
            ['supplier' => 2, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 55, 'receive_days' => 8, 'lines' => [
                ['AHLAD001', 2], ['APGRD001', 2], ['APWLD001', 1], ['ASFEX001', 4], ['AMCLM001', 2],
            ]],
            ['supplier' => 2, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 50, 'receive_days' => 5, 'lines' => [
                ['ACAPR001', 100], ['ACBPN001', 30], ['ASHEL001', 120], ['ASGOG001', 80], ['ASVST001', 80],
            ]],
            ['supplier' => 2, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 45, 'receive_days' => 6, 'lines' => [
                ['ASHRN001', 20], ['ACCLN001', 40], ['ACGBG001', 30], ['ACHWS001', 20], ['ACTEA001', 20],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 40, 'receive_days' => 4, 'request' => 7, 'lines' => [
                ['AOCHR001', 2], ['AOVCHR01', 4], ['ACAPR001', 20],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'received', 'days_ago' => 35, 'receive_days' => 5, 'request' => 8, 'lines' => [
                ['ADLAP001', 2],
            ]],
            ['supplier' => 0, 'warehouse' => 'ADEMO-WH-CENTRAL', 'status' => 'approved', 'days_ago' => 30, 'request' => 9, 'lines' => [
                ['ADRTR001', 2], ['AESAC001', 1],
            ]],
        ];

        foreach ($orders as $index => $definition) {
            $purchaseDate = now()->subDays($definition['days_ago'])->toDateString();
            $materialRequest = isset($definition['request']) ? $requests->get($definition['request']) : null;

            $order = $service->create([
                'supplier_id' => $suppliers->values()->get($definition['supplier'] % $suppliers->count())->id,
                'material_request_id' => $materialRequest?->id,
                'purchase_date' => $purchaseDate,
                'expected_date' => CarbonImmutable::parse($purchaseDate)->addDays(14)->toDateString(),
                'remarks' => AssetSetupSeeder::MARKER.' Procurement order '.($index + 1),
                'items' => collect($definition['lines'])->map(fn (array $line) => [
                    'item_id' => $itemByCode[$line[0]]->item_id,
                    'quantity' => $line[1],
                    'unit_price' => $priceByCode[$line[0]],
                ])->all(),
            ]);

            if ($definition['status'] === 'submitted') {
                continue;
            }

            $order = $service->approve($order);

            if ($definition['status'] === 'cancelled') {
                $service->cancel($order);

                continue;
            }

            if (! in_array($definition['status'], ['partial', 'received'], true)) {
                continue;
            }

            $receivedQuantities = collect($definition['lines'])
                ->mapWithKeys(fn (array $line) => [$line[0] => (float) ($line[2] ?? $line[1])])
                ->all();

            $receivedDate = CarbonImmutable::parse($purchaseDate)
                ->addDays($definition['receive_days'])
                ->toDateString();

            $this->receiveOrder(
                $service,
                $order,
                $warehouseByCode[$definition['warehouse']]->id,
                $receivedQuantities,
                $receivedDate,
            );
        }
    }

    /**
     * @param  array<string, float>  $receivedQuantities  item code => received quantity
     */
    private function receiveOrder(
        PurchaseOrderService $service,
        PurchaseOrder $order,
        int $warehouseId,
        array $receivedQuantities,
        string $receivedDate,
    ): void {
        $orderItems = $order->items()->with('item')->get();

        $lines = [];

        foreach ($orderItems as $orderItem) {
            $code = $orderItem->item->item_code;
            $quantity = (float) ($receivedQuantities[$code] ?? 0);

            if ($quantity <= 0) {
                continue;
            }

            $line = [
                'purchase_order_item_id' => $orderItem->id,
                'quantity' => $quantity,
                'unit_cost' => (float) $orderItem->unit_price,
            ];

            if ($orderItem->item->isSerialTracked()) {
                $line['serials'] = $this->makeSerials($orderItem->item, (int) $quantity, $receivedDate);
            }

            $lines[] = $line;
        }

        $service->receive($order, [
            'warehouse_id' => $warehouseId,
            'received_date' => $receivedDate,
            'remarks' => AssetSetupSeeder::MARKER.' Goods received',
            'items' => $lines,
        ]);
    }

    /**
     * @return array<int, array{serial_number: string, asset_tag?: string, barcode: string, warranty_expiry: ?string}>
     */
    private function makeSerials(ItemName $item, int $quantity, string $receivedDate): array
    {
        $serials = [];

        for ($index = 0; $index < $quantity; $index++) {
            $this->serialCounter++;
            $this->assetTagCounter++;

            $serial = [
                'serial_number' => 'ADEMO-SN-'.str_pad((string) $this->serialCounter, 5, '0', STR_PAD_LEFT),
                'barcode' => 'ADEMO-BC-'.str_pad((string) $this->serialCounter, 5, '0', STR_PAD_LEFT),
            ];

            if ($item->isAsset()) {
                $serial['asset_tag'] = 'ADEMO-AST-'.str_pad((string) $this->assetTagCounter, 5, '0', STR_PAD_LEFT);
                $serial['warranty_expiry'] = CarbonImmutable::parse($receivedDate)->addMonths(24)->toDateString();
            }

            $serials[] = $serial;
        }

        return $serials;
    }
}
