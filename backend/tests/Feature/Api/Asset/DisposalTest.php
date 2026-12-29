<?php

use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventoryDisposal;
use App\Models\InventoryTransaction;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\User;

function createDisposal(User $actor, InventoryWarehouse $store, array $items, array $overrides = []): array
{
    return test()->actingAs($actor, 'sanctum')
        ->postJson('/api/asset/disposals', array_merge([
            'warehouse_id' => $store->id,
            'reason' => 'Damaged stock',
            'items' => $items,
        ], $overrides))
        ->assertCreated()
        ->json('data');
}

describe('disposals', function () {
    it('lists disposals with filters, shows one and enforces permissions', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, $store, $item, 10);
        receiveIntoStore($actor, $otherStore, $item, 5);

        $first = createDisposal($actor, $store, [['item_id' => $item->item_id, 'quantity' => 2]]);
        createDisposal($actor, $otherStore, [['item_id' => $item->item_id, 'quantity' => 1]]);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/disposals')
            ->assertOk()
            ->assertJsonCount(2, 'data.disposals')
            ->assertJsonCount(3, 'data.statuses');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/disposals?warehouse_id={$store->id}&status=draft")
            ->assertOk()
            ->assertJsonCount(1, 'data.disposals')
            ->assertJsonPath('data.disposals.0.id', $first['id']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/disposals/{$first['id']}")
            ->assertOk()
            ->assertJsonPath('data.id', $first['id'])
            ->assertJsonPath('data.items.0.quantity', 2);

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/disposals')->assertForbidden();
        $this->actingAs($other, 'sanctum')->getJson("/api/asset/disposals/{$first['id']}")->assertForbidden();
        $this->actingAs($other, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'x',
                'items' => [['item_id' => $item->item_id, 'quantity' => 1]],
            ])
            ->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/disposals/{$first['id']}/approve")->assertForbidden();
        $this->actingAs($other, 'sanctum')->postJson("/api/asset/disposals/{$first['id']}/dispose")->assertForbidden();
        $this->actingAs($other, 'sanctum')->deleteJson("/api/asset/disposals/{$first['id']}")->assertForbidden();
    });

    it('validates disposal store input including aggregated quantity stock', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $cement = ItemName::factory()->nonAsset()->create();
        $laptop = ItemName::factory()->create();
        receiveIntoStore($actor, $store, $cement, 3);
        receiveIntoStore($actor, $store, $laptop, 1, ['LAP-1']);
        $serial = $laptop->serials()->firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id', 'reason', 'items'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'Bad',
                'items' => [['item_id' => 999999, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.item_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'Bad',
                'items' => [['item_id' => $laptop->item_id, 'quantity' => 2, 'serial_id' => $serial->id]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.serial_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'Bad',
                'items' => [['item_id' => $laptop->item_id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.serial_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'Bad',
                'items' => [
                    ['item_id' => $cement->item_id, 'quantity' => 2],
                    ['item_id' => $cement->item_id, 'quantity' => 2],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items'], 'data');

        expect(InventoryDisposal::count())->toBe(0);
    });

    it('rejects a serial that is assigned to an employee', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        receiveIntoStore($actor, $store, $item, 1, ['LAP-1']);
        $asset = InventoryAsset::firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", ['employee_id' => Employee::factory()->create()->id])
            ->assertCreated();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/disposals', [
                'warehouse_id' => $store->id,
                'reason' => 'Broken',
                'items' => [['item_id' => $item->item_id, 'quantity' => 1, 'serial_id' => $asset->serial_id]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.serial_id'], 'data');
    });

    it('writes off quantity stock on disposal and records the ledger', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, $store, $item, 5);
        $disposal = createDisposal($actor, $store, [['item_id' => $item->item_id, 'quantity' => 2]]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', InventoryDisposal::STATUS_APPROVED);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/approve")
            ->assertUnprocessable();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/dispose")
            ->assertOk()
            ->assertJsonPath('data.status', InventoryDisposal::STATUS_DISPOSED);

        expect(stockOf($store, $item))->toBe(3.0)
            ->and(InventoryDisposal::find($disposal['id'])->approved_by)->toBe($actor->id)
            ->and(InventoryDisposal::find($disposal['id'])->disposed_by)->toBe($actor->id)
            ->and(InventoryDisposal::find($disposal['id'])->approved_at)->not->toBeNull()
            ->and(InventoryDisposal::find($disposal['id'])->disposed_at)->not->toBeNull();

        $this->assertDatabaseHas('inventory_transactions', [
            'item_id' => $item->item_id,
            'transaction_type' => InventoryTransaction::TYPE_DISPOSAL,
            'quantity' => 2,
            'from_warehouse_id' => $store->id,
            'reference_type' => InventoryDisposal::class,
            'reference_id' => $disposal['id'],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/approve")
            ->assertUnprocessable();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/dispose")
            ->assertUnprocessable();
    });

    it('disposes a serial unit and clears its location', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        receiveIntoStore($actor, $store, $item, 1, ['LAP-1']);
        $asset = InventoryAsset::firstOrFail();

        $disposal = createDisposal($actor, $store, [
            ['item_id' => $item->item_id, 'quantity' => 1, 'serial_id' => $asset->serial_id],
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/dispose")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');

        $this->actingAs($actor, 'sanctum')->postJson("/api/asset/disposals/{$disposal['id']}/approve")->assertOk();
        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/disposals/{$disposal['id']}/dispose")
            ->assertOk();

        $serial = $asset->serial->fresh();
        expect($serial->status)->toBe(InventoryAsset::STATUS_DISPOSED)
            ->and($serial->current_warehouse_id)->toBeNull()
            ->and($serial->current_employee_id)->toBeNull()
            ->and(stockOf($store, $item))->toBe(0.0);

        $this->assertDatabaseHas('inventory_transactions', [
            'serial_id' => $serial->id,
            'transaction_type' => InventoryTransaction::TYPE_DISPOSAL,
            'quantity' => 1,
            'from_warehouse_id' => $store->id,
        ]);
    });
});
