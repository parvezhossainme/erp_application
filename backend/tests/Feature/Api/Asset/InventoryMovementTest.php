<?php

use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransfer;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\User;

describe('transfers', function () {
    it('lists transfers with filters, shows one and refuses without permission', function () {
        $actor = adminUser();
        $from = InventoryWarehouse::factory()->create();
        $to = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, $from, $item, 5);

        $transferId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 2]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/transfers')
            ->assertOk()
            ->assertJsonCount(1, 'data.transfers')
            ->assertJsonCount(5, 'data.statuses');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/transfers?status=requested&from_warehouse_id={$from->id}&to_warehouse_id={$to->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.transfers');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/transfers?status=received')
            ->assertOk()
            ->assertJsonCount(0, 'data.transfers');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/transfers/{$transferId}")
            ->assertOk()
            ->assertJsonPath('data.id', $transferId)
            ->assertJsonPath('data.items.0.requested_qty', 2);

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/transfers')->assertForbidden();
        $this->actingAs($other, 'sanctum')->getJson("/api/asset/transfers/{$transferId}")->assertForbidden();
        $this->actingAs($other, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/approve")->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/dispatch")->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/receive")->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/cancel")->assertForbidden();
    });

    it('validates transfer store input', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $inactive = InventoryWarehouse::factory()->inactive()->create();
        $item = ItemName::factory()->nonAsset()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from_warehouse_id', 'to_warehouse_id', 'items'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $store->id,
                'to_warehouse_id' => $store->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['to_warehouse_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $inactive->id,
                'to_warehouse_id' => $store->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from_warehouse_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $store->id,
                'to_warehouse_id' => InventoryWarehouse::factory()->create()->id,
                'items' => [
                    ['item_id' => $item->item_id, 'quantity' => 1],
                    ['item_id' => $item->item_id, 'quantity' => 2],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.item_id', 'items.1.item_id'], 'data');
    });

    it('rejects out-of-order transfer state transitions', function () {
        $actor = adminUser();
        $from = InventoryWarehouse::factory()->create();
        $to = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, $from, $item, 5);

        $transferId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/transfers/{$transferId}/dispatch")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/transfers/{$transferId}/receive")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/approve")->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/transfers/{$transferId}/approve")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/transfers/{$transferId}/receive")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('fails dispatch when the only units in stock are damaged', function () {
        $actor = adminUser();
        $from = InventoryWarehouse::factory()->create();
        $to = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        receiveIntoStore($actor, $from, $item, 1, ['SN-1']);
        $item->serials()->update(['status' => InventoryAsset::STATUS_DAMAGED]);

        $transferId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data.id');
        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/approve")->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/transfers/{$transferId}/dispatch")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items'], 'data');

        expect(InventoryTransfer::find($transferId)->status)->toBe(InventoryTransfer::STATUS_APPROVED)
            ->and(stockOf($from, $item))->toBe(1.0);
    });

    it('moves the dispatched serials and writes the transfer ledger rows', function () {
        $actor = adminUser();
        $from = InventoryWarehouse::factory()->create();
        $to = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        receiveIntoStore($actor, $from, $item, 2, ['SN-1', 'SN-2']);

        $transferId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/transfers', [
                'from_warehouse_id' => $from->id,
                'to_warehouse_id' => $to->id,
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->json('data.id');
        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/approve")->assertOk();
        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/dispatch")->assertOk();

        $inTransit = $item->serials()->where('status', InventoryAsset::STATUS_IN_TRANSIT)->get();
        expect($inTransit)->toHaveCount(1)
            ->and($inTransit->first()->current_warehouse_id)->toBeNull()
            ->and(stockOf($from, $item))->toBe(1.0)
            ->and(stockOf($to, $item))->toBe(0.0);

        $transfer = InventoryTransfer::findOrFail($transferId);
        $this->assertDatabaseHas('inventory_transactions', [
            'item_id' => $item->item_id,
            'serial_id' => $inTransit->first()->id,
            'transaction_type' => InventoryTransaction::TYPE_TRANSFER_OUT,
            'from_warehouse_id' => $from->id,
            'to_warehouse_id' => $to->id,
            'reference_type' => InventoryTransfer::class,
            'reference_id' => $transfer->id,
        ]);

        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/transfers/{$transferId}/receive")->assertOk();

        $moved = $inTransit->first()->fresh();
        expect($moved->status)->toBe(InventoryAsset::STATUS_IN_STOCK)
            ->and($moved->current_warehouse_id)->toBe($to->id)
            ->and($item->serials()->where('status', InventoryAsset::STATUS_IN_STOCK)->where('current_warehouse_id', $from->id)->count())->toBe(1)
            ->and(stockOf($to, $item))->toBe(1.0);

        $this->assertDatabaseHas('inventory_transactions', [
            'item_id' => $item->item_id,
            'serial_id' => $moved->id,
            'transaction_type' => InventoryTransaction::TYPE_TRANSFER_IN,
            'from_warehouse_id' => $from->id,
            'to_warehouse_id' => $to->id,
        ]);
    });
});

describe('stocks and ledger', function () {
    it('lists stocks with warehouse, item and low-stock filters', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $low = ItemName::factory()->nonAsset()->create(['minimum_stock' => 5]);
        $healthy = ItemName::factory()->nonAsset()->create(['minimum_stock' => 5]);
        receiveIntoStore($actor, $store, $low, 4);
        receiveIntoStore($actor, $store, $healthy, 10);
        receiveIntoStore($actor, $otherStore, $healthy, 2);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/stocks')
            ->assertOk()
            ->assertJsonCount(3, 'data.stocks')
            ->assertJsonPath('data.meta.total', 3);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stocks?warehouse_id={$store->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.stocks');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stocks?item_id={$low->item_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.stocks')
            ->assertJsonPath('data.stocks.0.available_quantity', 4);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/stocks?low_stock=1')
            ->assertOk()
            ->assertJsonCount(2, 'data.stocks');

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/stocks')->assertForbidden();
    });

    it('lists stock transactions with filters and types', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 10);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 2,
            ])
            ->assertCreated();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/stock-transactions')
            ->assertOk()
            ->assertJsonCount(2, 'data.transactions')
            ->assertJsonCount(6, 'data.types');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/stock-transactions?transaction_type=employee_issue')
            ->assertOk()
            ->assertJsonCount(1, 'data.transactions')
            ->assertJsonPath('data.transactions.0.employee_id', $employee->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stock-transactions?item_id={$item->item_id}&warehouse_id={$store->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data.transactions');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stock-transactions?warehouse_id={$otherStore->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.transactions');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stock-transactions?employee_id={$employee->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.transactions');

        $today = now()->toDateString();
        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/stock-transactions?date_from={$today}&date_to={$today}")
            ->assertOk()
            ->assertJsonCount(2, 'data.transactions');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/stock-transactions?date_to='.now()->subDay()->toDateString())
            ->assertOk()
            ->assertJsonCount(0, 'data.transactions');

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/stock-transactions')->assertForbidden();
    });
});
