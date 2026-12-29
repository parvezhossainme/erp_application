<?php

use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\User;
use App\Models\WorkOrder;

describe('employee inventory', function () {
    it('lists employee inventory with filters, shows returns and enforces permissions', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 10);

        $issueId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 3,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/employee-inventory/{$issueId}/return", [
                'quantity' => 1,
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
            ])
            ->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/employee-inventory')
            ->assertOk()
            ->assertJsonCount(1, 'data.employee_inventory')
            ->assertJsonPath('data.employee_inventory.0.outstanding_qty', 2);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/employee-inventory?employee_id={$employee->id}&status=issued&warehouse_id={$store->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.employee_inventory');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/employee-inventory?status=returned')
            ->assertOk()
            ->assertJsonCount(0, 'data.employee_inventory');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/employee-inventory/{$issueId}")
            ->assertOk()
            ->assertJsonPath('data.returns.0.quantity', 1);

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/employee-inventory')->assertForbidden();
        $this->actingAs($other, 'sanctum')->getJson("/api/asset/employee-inventory/{$issueId}")->assertForbidden();
        $this->actingAs($other, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 1,
            ])
            ->assertForbidden();
        $this->actingAs($other, 'sanctum')
            ->postJson("/api/asset/employee-inventory/{$issueId}/return", [
                'quantity' => 1,
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
            ])
            ->assertForbidden();
    });

    it('validates issue input, stock and serial rules', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $inactiveStore = InventoryWarehouse::factory()->inactive()->create();
        $employee = Employee::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $serialItem = ItemName::factory()->nonAsset()->serialTracked()->create();
        receiveIntoStore($actor, $store, $item, 2);
        receiveIntoStore($actor, $store, $serialItem, 1, ['SER-1']);
        $serial = $serialItem->serials()->firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id', 'employee_id', 'item_id', 'quantity'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $inactiveStore->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id', 'quantity'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $serialItem->item_id,
                'quantity' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $serialItem->item_id,
                'quantity' => 2,
                'serial_id' => $serial->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $otherStore->id,
                'employee_id' => $employee->id,
                'item_id' => $serialItem->item_id,
                'quantity' => 1,
                'serial_id' => $serial->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['serial_id'], 'data');
    });

    it('issues a serial-tracked unit and takes it back into the chosen store', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $destination = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->serialTracked()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 1, ['TOOL-1']);
        $serial = $item->serials()->firstOrFail();

        $issueId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 1,
                'serial_id' => $serial->id,
            ])
            ->assertCreated()
            ->json('data.id');

        expect($serial->fresh()->status)->toBe(InventoryAsset::STATUS_ASSIGNED)
            ->and($serial->fresh()->current_employee_id)->toBe($employee->id)
            ->and($serial->fresh()->current_warehouse_id)->toBeNull()
            ->and(stockOf($store, $item))->toBe(0.0);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/employee-inventory/{$issueId}/return", [
                'quantity' => 1,
                'destination_warehouse_id' => $destination->id,
                'condition' => 'fair',
            ])
            ->assertOk();

        expect($serial->fresh()->status)->toBe(InventoryAsset::STATUS_IN_STOCK)
            ->and($serial->fresh()->condition)->toBe('fair')
            ->and($serial->fresh()->current_warehouse_id)->toBe($destination->id)
            ->and($serial->fresh()->current_employee_id)->toBeNull()
            ->and(stockOf($destination, $item))->toBe(1.0);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/employee-inventory/{$issueId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'returned')
            ->assertJsonPath('data.outstanding_qty', 0);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/employee-inventory/{$issueId}/return", [
                'quantity' => 1,
                'destination_warehouse_id' => $destination->id,
                'condition' => 'good',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('validates return input', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $inactiveStore = InventoryWarehouse::factory()->inactive()->create();
        $item = ItemName::factory()->nonAsset()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 5);

        $issueId = $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/employee-inventory/issue', [
                'warehouse_id' => $store->id,
                'employee_id' => $employee->id,
                'item_id' => $item->item_id,
                'quantity' => 2,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/employee-inventory/{$issueId}/return", [
                'quantity' => 1,
                'destination_warehouse_id' => $inactiveStore->id,
                'condition' => 'broken',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_warehouse_id', 'condition'], 'data');
    });
});

describe('asset register', function () {
    it('lists assets with search and filters and shows custody history', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create(['item_name' => 'Company Laptop']);
        $otherItem = ItemName::factory()->create(['item_name' => 'Printer']);
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 2, ['LAP-1', 'LAP-2']);
        receiveIntoStore($actor, $otherStore, $otherItem, 1, ['PRN-1']);

        $assets = InventoryAsset::orderBy('id')->get();
        $first = $assets[0];
        $first->update(['asset_tag' => 'AST-100']);
        $second = $assets[1];

        $assignmentId = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$first->id}/assign", ['employee_id' => $employee->id])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/assets')
            ->assertOk()
            ->assertJsonCount(3, 'data.assets')
            ->assertJsonCount(5, 'data.statuses')
            ->assertJsonCount(5, 'data.conditions');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/assets?search=AST-100')
            ->assertOk()
            ->assertJsonCount(1, 'data.assets')
            ->assertJsonPath('data.assets.0.id', $first->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/assets?search=PRN-1')
            ->assertOk()
            ->assertJsonCount(1, 'data.assets');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/assets?search=Laptop')
            ->assertOk()
            ->assertJsonCount(2, 'data.assets');

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/assets?status=assigned')
            ->assertOk()
            ->assertJsonCount(1, 'data.assets')
            ->assertJsonPath('data.assets.0.id', $first->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/assets?employee_id={$employee->id}&item_id={$item->item_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.assets')
            ->assertJsonPath('data.assets.0.id', $first->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/assets?warehouse_id={$store->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.assets')
            ->assertJsonPath('data.assets.0.id', $second->id);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/assets?warehouse_id={$otherStore->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.assets')
            ->assertJsonPath('data.assets.0.id', $assets[2]->id);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/asset-assignments/{$assignmentId}/return", [
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
            ])
            ->assertOk();

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/assets/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.assignments.0.id', $assignmentId)
            ->assertJsonPath('data.returns.0.destination_warehouse_id', $store->id);

        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->getJson('/api/asset/assets')->assertForbidden();
        $this->actingAs($other, 'sanctum')->getJson("/api/asset/assets/{$second->id}")->assertForbidden();
    });

    it('validates asset assignment input and records the work order', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        $employee = Employee::factory()->create();
        $deletedEmployee = Employee::factory()->create();
        $deletedEmployee->delete();
        receiveIntoStore($actor, $store, $item, 1, ['LAP-1']);
        $asset = InventoryAsset::firstOrFail();
        $workOrder = WorkOrder::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", ['employee_id' => $deletedEmployee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", [
                'employee_id' => $employee->id,
                'work_order_id' => WorkOrder::factory()->pending()->create()->id,
                'expected_return_date' => 'not-a-date',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['work_order_id', 'expected_return_date'], 'data');

        $assignmentId = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", [
                'employee_id' => $employee->id,
                'work_order_id' => $workOrder->id,
                'expected_return_date' => '2026-12-31',
            ])
            ->assertCreated()
            ->json('data.id');

        expect(AssetAssignment::find($assignmentId)->work_order_id)->toBe($workOrder->id);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", ['employee_id' => $employee->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('validates asset return input and stores the return details', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $inactiveStore = InventoryWarehouse::factory()->inactive()->create();
        $item = ItemName::factory()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore($actor, $store, $item, 1, ['LAP-1']);
        $asset = InventoryAsset::firstOrFail();

        $assignmentId = $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", ['employee_id' => $employee->id])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/asset-assignments/{$assignmentId}/return", [
                'destination_warehouse_id' => $inactiveStore->id,
                'condition' => 'broken',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['destination_warehouse_id', 'condition'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/asset-assignments/{$assignmentId}/return", [
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
                'reason' => 'Project finished',
                'remarks' => 'Screen scratched',
            ])
            ->assertOk();

        $assignment = AssetAssignment::findOrFail($assignmentId);
        $this->assertDatabaseHas('asset_returns', [
            'asset_assignment_id' => $assignmentId,
            'destination_warehouse_id' => $store->id,
            'condition' => 'good',
            'return_reason' => 'Project finished',
            'remarks' => 'Screen scratched',
            'received_by' => $actor->id,
        ]);
        expect($assignment->status)->toBe(AssetAssignment::STATUS_RETURNED)
            ->and($assignment->returned_date)->not->toBeNull();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/asset-assignments/{$assignmentId}/return", [
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status'], 'data');
    });

    it('refuses asset assign and return without permission', function () {
        $actor = User::factory()->create();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        $employee = Employee::factory()->create();
        receiveIntoStore(adminUser(), $store, $item, 1, ['LAP-1']);
        $asset = InventoryAsset::firstOrFail();

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/assets/{$asset->id}/assign", ['employee_id' => $employee->id])
            ->assertForbidden();

        $assignment = AssetAssignment::create([
            'asset_id' => $asset->id,
            'employee_id' => $employee->id,
            'warehouse_id' => $store->id,
            'assigned_date' => '2026-10-12',
            'status' => AssetAssignment::STATUS_ASSIGNED,
        ]);

        $this->actingAs($actor, 'sanctum')
            ->postJson("/api/asset/asset-assignments/{$assignment->id}/return", [
                'destination_warehouse_id' => $store->id,
                'condition' => 'good',
            ])
            ->assertForbidden();
    });
});
