<?php

use App\Models\InventoryAsset;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;

function procurementRequest(User $actor, InventoryWarehouse $store, array $items, array $overrides = []): array
{
    return test()->actingAs($actor, 'sanctum')
        ->postJson('/api/asset/material-requests', array_merge([
            'warehouse_id' => $store->id,
            'priority' => 'normal',
            'items' => $items,
        ], $overrides))
        ->assertCreated()
        ->json('data');
}

function procurementApproveRequest(User $actor, array $request, ?float $approvedQty = null): void
{
    $lines = collect($request['items'])->map(fn (array $line) => [
        'id' => $line['id'],
        'approved_qty' => $approvedQty ?? (float) $line['requested_qty'],
    ])->all();

    test()->actingAs($actor, 'sanctum')
        ->postJson("/api/asset/material-requests/{$request['id']}/approve", ['items' => $lines])
        ->assertOk();
}

function procurementOrder(User $actor, array $overrides = []): array
{
    return test()->actingAs($actor, 'sanctum')
        ->postJson('/api/asset/purchase-orders', array_merge([
            'supplier_id' => Supplier::factory()->create()->id,
            'purchase_date' => '2026-10-12',
            'items' => [['item_id' => ItemName::factory()->nonAsset()->create()->item_id, 'quantity' => 2, 'unit_price' => 50]],
        ], $overrides))
        ->json('data');
}

describe('material requests', function () {
    it('lists material requests with filters and loads their details', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $workOrder = WorkOrder::factory()->create();

        $first = procurementRequest($actor, $store, [['item_id' => $item->item_id, 'requested_qty' => 4]], [
            'work_order_id' => $workOrder->id,
        ]);
        procurementRequest($actor, $otherStore, [['item_id' => $item->item_id, 'requested_qty' => 1]]);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/material-requests')
            ->assertOk()
            ->assertJsonCount(2, 'data.material_requests')
            ->assertJsonCount(6, 'data.statuses')
            ->assertJsonCount(4, 'data.priorities');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/material-requests?warehouse_id={$store->id}&status=submitted")
            ->assertOk()
            ->assertJsonCount(1, 'data.material_requests')
            ->assertJsonPath('data.material_requests.0.id', $first['id']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/material-requests?work_order_id={$workOrder->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.material_requests');

        procurementApproveRequest($actor, $first);

        $order = procurementOrder($actor, [
            'material_request_id' => $first['id'],
            'items' => [['item_id' => $item->item_id, 'quantity' => 2, 'unit_price' => 10]],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/material-requests/{$first['id']}")
            ->assertOk()
            ->assertJsonPath('data.material_request.id', $first['id'])
            ->assertJsonPath('data.purchase_orders.0.id', $order['id']);
    });

    it('refuses material request endpoints without permission', function () {
        $actor = User::factory()->create();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $request = MaterialRequest::create([
            'request_no' => 'MR-TEST-1',
            'warehouse_id' => $store->id,
            'request_date' => '2026-10-12',
            'priority' => 'normal',
            'status' => MaterialRequest::STATUS_SUBMITTED,
        ]);

        $this->actingAs($actor, 'sanctum')->getJson('/api/asset/material-requests')->assertForbidden();
        $this->actingAs($actor, 'sanctum')->getJson("/api/asset/material-requests/{$request->id}")->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/material-requests', [
                'warehouse_id' => $store->id,
                'priority' => 'normal',
                'items' => [['item_id' => $item->item_id, 'requested_qty' => 1]],
            ])
            ->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request->id}/approve", ['items' => []])
            ->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request->id}/reject")
            ->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request->id}/cancel")
            ->assertForbidden();
    });

    it('validates material request store input', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $inactiveStore = InventoryWarehouse::factory()->inactive()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $inactiveItem = ItemName::factory()->nonAsset()->inactive()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/material-requests', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id', 'priority', 'items'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/material-requests', [
                'warehouse_id' => $inactiveStore->id,
                'priority' => 'urgent',
                'items' => [['item_id' => $item->item_id, 'requested_qty' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/material-requests', [
                'warehouse_id' => $store->id,
                'priority' => 'someday',
                'request_date' => '2026-10-12',
                'required_date' => '2026-10-10',
                'items' => [['item_id' => $item->item_id, 'requested_qty' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['priority', 'required_date'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/material-requests', [
                'warehouse_id' => $store->id,
                'priority' => 'normal',
                'items' => [
                    ['item_id' => $inactiveItem->item_id, 'requested_qty' => 1],
                    ['item_id' => $item->item_id, 'requested_qty' => 0],
                    ['item_id' => $item->item_id, 'requested_qty' => 2],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.item_id', 'items.1.requested_qty', 'items.2.item_id'], 'data');
    });

    it('validates approval lines and rejects invalid state transitions', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $request = procurementRequest($actor, $store, [['item_id' => $item->item_id, 'requested_qty' => 5]]);
        $other = procurementRequest($actor, $store, [['item_id' => $item->item_id, 'requested_qty' => 3]]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request['id']}/approve", [
                'items' => [['id' => $other['items'][0]['id'], 'approved_qty' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request['id']}/approve", [
                'items' => [['id' => $request['items'][0]['id'], 'approved_qty' => 6]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items'], 'data');

        procurementApproveRequest($actor, $request, 4);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request['id']}/approve", [
                'items' => [['id' => $request['items'][0]['id'], 'approved_qty' => 4]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request['id']}/reject")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$other['id']}/reject", ['remarks' => 'Not needed'])
            ->assertOk()
            ->assertJsonPath('data.status', MaterialRequest::STATUS_REJECTED);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$other['id']}/reject")
            ->assertUnprocessable();
    });

    it('refuses to cancel an approved request that has purchase orders', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $request = procurementRequest($actor, $store, [['item_id' => $item->item_id, 'requested_qty' => 5]]);
        procurementApproveRequest($actor, $request);

        procurementOrder($actor, [
            'material_request_id' => $request['id'],
            'items' => [['item_id' => $item->item_id, 'quantity' => 2, 'unit_price' => 10]],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/material-requests/{$request['id']}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('recalculates the purchased status when one of two purchase orders is cancelled', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $request = procurementRequest($actor, $store, [['item_id' => $item->item_id, 'requested_qty' => 10]]);
        procurementApproveRequest($actor, $request);

        $first = procurementOrder($actor, [
            'material_request_id' => $request['id'],
            'items' => [['item_id' => $item->item_id, 'quantity' => 4, 'unit_price' => 10]],
        ]);
        $second = procurementOrder($actor, [
            'material_request_id' => $request['id'],
            'items' => [['item_id' => $item->item_id, 'quantity' => 6, 'unit_price' => 10]],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$second['id']}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseOrder::STATUS_CANCELLED);

        expect(MaterialRequest::find($request['id'])->status)->toBe(MaterialRequest::STATUS_PARTIALLY_PURCHASED)
            ->and(MaterialRequestItem::find($request['items'][0]['id'])->purchased_qty)->toBe(4.0);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$first['id']}/cancel")
            ->assertOk();

        expect(MaterialRequest::find($request['id'])->status)->toBe(MaterialRequest::STATUS_APPROVED)
            ->and(MaterialRequestItem::find($request['items'][0]['id'])->purchased_qty)->toBe(0.0);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/material-requests/open')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $request['id']);
    });
});

describe('purchase orders', function () {
    it('lists and shows purchase orders with filters and relations', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $supplier = Supplier::factory()->create();
        $item = ItemName::factory()->create();

        $order = approvedPurchaseOrder($actor, $item, 1);
        $order->update(['supplier_id' => $supplier->id]);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/purchase-orders')
            ->assertOk()
            ->assertJsonCount(1, 'data.purchase_orders')
            ->assertJsonCount(5, 'data.statuses');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/purchase-orders?status=approved&supplier_id={$supplier->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.purchase_orders')
            ->assertJsonPath('data.purchase_orders.0.id', $order->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/purchase-orders?status=received')
            ->assertOk()
            ->assertJsonCount(0, 'data.purchase_orders');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $order->items->first()->id, 'quantity' => 1, 'serials' => [['serial_number' => 'SN-1']]]],
            ])
            ->assertCreated();

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/purchase-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.receipts.0.items.0.serial_numbers.0', 'SN-1');
    });

    it('refuses purchase order endpoints without permission', function () {
        $actor = User::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $order = PurchaseOrder::create([
            'po_no' => 'PO-TEST-1',
            'supplier_id' => Supplier::factory()->create()->id,
            'purchase_date' => '2026-10-12',
            'status' => PurchaseOrder::STATUS_SUBMITTED,
        ]);

        $this->actingAs($actor, 'sanctum')->getJson('/api/asset/purchase-orders')->assertForbidden();
        $this->actingAs($actor, 'sanctum')->getJson("/api/asset/purchase-orders/{$order->id}")->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->create()->id,
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $item->item_id, 'quantity' => 1, 'unit_price' => 10]],
            ])
            ->assertForbidden();
        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/purchase-orders/{$order->id}/approve")->assertForbidden();
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", ['warehouse_id' => InventoryWarehouse::factory()->create()->id, 'items' => []])
            ->assertForbidden();
        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/purchase-orders/{$order->id}/cancel")->assertForbidden();
    });

    it('validates purchase order store input and calculates totals', function () {
        $actor = adminUser();
        $item = ItemName::factory()->nonAsset()->create();
        $store = InventoryWarehouse::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id', 'purchase_date', 'items'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->inactive()->create()->id,
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $item->item_id, 'quantity' => 1, 'unit_price' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->pending()->create()->id,
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $item->item_id, 'quantity' => 1, 'unit_price' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id'], 'data');

        $pendingItem = ItemName::factory()->nonAsset()->create();
        $unapprovedRequest = procurementRequest($actor, $store, [['item_id' => $pendingItem->item_id, 'requested_qty' => 2]]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->create()->id,
                'material_request_id' => $unapprovedRequest['id'],
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $pendingItem->item_id, 'quantity' => 1, 'unit_price' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['material_request_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->create()->id,
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $item->item_id, 'quantity' => 0, 'unit_price' => -1, 'discount' => -1, 'tax' => -1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity', 'items.0.unit_price', 'items.0.discount', 'items.0.tax'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/purchase-orders', [
                'supplier_id' => Supplier::factory()->create()->id,
                'purchase_date' => '2026-10-12',
                'items' => [['item_id' => $item->item_id, 'quantity' => 3, 'unit_price' => 20, 'discount' => 5, 'tax' => 2]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', 60)
            ->assertJsonPath('data.discount', 5)
            ->assertJsonPath('data.tax', 2)
            ->assertJsonPath('data.grand_total', 57);
    });

    it('rejects approving a purchase order that is not submitted', function () {
        $actor = adminUser();
        $item = ItemName::factory()->nonAsset()->create();
        $order = approvedPurchaseOrder($actor, $item, 1);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/approve")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('validates goods receipt lines, serials and the receiving store', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $inactiveStore = InventoryWarehouse::factory()->inactive()->create();
        $item = ItemName::factory()->create();
        $order = approvedPurchaseOrder($actor, $item, 2);
        $orderItemId = $order->items->first()->id;
        $otherOrder = approvedPurchaseOrder($actor, ItemName::factory()->nonAsset()->create(), 2);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $inactiveStore->id,
                'items' => [['purchase_order_item_id' => $orderItemId, 'quantity' => 1, 'serials' => [['serial_number' => 'SN-1']]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $otherOrder->items->first()->id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.purchase_order_item_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $orderItemId, 'quantity' => 1.5, 'serials' => [['serial_number' => 'SN-1']]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.serials'], 'data');

        receiveIntoStore($actor, $store, $item, 1, ['SN-EXISTING']);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $orderItemId, 'quantity' => 1, 'serials' => [['serial_number' => 'SN-EXISTING']]]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.serials.0.serial_number'], 'data');
    });

    it('receives partial then full quantities, then refuses cancellation', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $order = approvedPurchaseOrder($actor, $item, 10);
        $lineId = $order->items->first()->id;

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $lineId, 'quantity' => 4]],
            ])
            ->assertCreated();

        expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_PARTIALLY_RECEIVED);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $lineId, 'quantity' => 6]],
            ])
            ->assertCreated();

        expect($order->fresh()->status)->toBe(PurchaseOrder::STATUS_RECEIVED)
            ->and(stockOf($store, $item))->toBe(10.0);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/cancel")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [['purchase_order_item_id' => $lineId, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('registers asset serial metadata on receipt', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        $order = approvedPurchaseOrder($actor, $item, 1);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order->id}/receive", [
                'warehouse_id' => $store->id,
                'items' => [[
                    'purchase_order_item_id' => $order->items->first()->id,
                    'quantity' => 1,
                    'unit_cost' => 750,
                    'serials' => [[
                        'serial_number' => 'LAP-001',
                        'asset_tag' => 'AST-001',
                        'barcode' => 'BAR-001',
                        'warranty_expiry' => '2028-01-01',
                    ]],
                ]],
            ])
            ->assertCreated();

        $asset = InventoryAsset::firstOrFail();
        expect($asset->asset_tag)->toBe('AST-001')
            ->and((float) $asset->purchase_cost)->toBe(750.0)
            ->and($asset->serial->serial_number)->toBe('LAP-001')
            ->and($asset->serial->barcode)->toBe('BAR-001')
            ->and($asset->serial->warranty_expiry->toDateString())->toBe('2028-01-01')
            ->and($asset->serial->current_warehouse_id)->toBe($store->id);
    });

    it('cancels a submitted purchase order and refuses to cancel it twice', function () {
        $actor = adminUser();
        $item = ItemName::factory()->nonAsset()->create();
        $order = procurementOrder($actor, [
            'items' => [['item_id' => $item->item_id, 'quantity' => 1, 'unit_price' => 10]],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order['id']}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', PurchaseOrder::STATUS_CANCELLED);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order['id']}/cancel")
            ->assertUnprocessable();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/purchase-orders/{$order['id']}/approve")
            ->assertUnprocessable();
    });
});
