<?php

use App\Models\Employee;
use App\Models\InventoryAsset;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\User;

describe('units', function () {
    it('lists units with search and status filters and requires the view permission', function () {
        InventoryUnit::factory()->create(['name' => 'Kilogram', 'short_name' => 'kg']);
        InventoryUnit::factory()->create(['name' => 'Litre', 'short_name' => 'L', 'status' => false]);

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/units')
            ->assertOk()
            ->assertJsonCount(2, 'data.units')
            ->assertJsonPath('data.meta.total', 2);

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/units?search=Kilo')
            ->assertOk()
            ->assertJsonCount(1, 'data.units')
            ->assertJsonPath('data.units.0.short_name', 'kg');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/units?status=0')
            ->assertOk()
            ->assertJsonCount(1, 'data.units')
            ->assertJsonPath('data.units.0.name', 'Litre');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/asset/units')
            ->assertForbidden();
    });

    it('lists only active units as options', function () {
        InventoryUnit::factory()->create();
        InventoryUnit::factory()->create(['status' => false]);

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/units/options')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    });

    it('shows a unit and validates store and update input', function () {
        $actor = adminUser();
        $unit = InventoryUnit::factory()->create(['name' => 'Piece', 'short_name' => 'pcs']);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/units/{$unit->id}")
            ->assertOk()
            ->assertJsonPath('data.short_name', 'pcs');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/units', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'short_name'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/units', ['name' => 'Piece', 'short_name' => 'pc'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/units/{$unit->id}", ['name' => 'Piece', 'short_name' => 'pcs'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Piece');

        InventoryUnit::factory()->create(['name' => 'Box', 'short_name' => 'box']);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/units/{$unit->id}", ['name' => 'Box', 'short_name' => 'pcs'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name'], 'data');
    });

    it('refuses unit create and update without permission', function () {
        $unit = InventoryUnit::factory()->create();
        $actor = User::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/units', ['name' => 'Box', 'short_name' => 'box'])
            ->assertForbidden();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/units/{$unit->id}", ['name' => 'Box', 'short_name' => 'box'])
            ->assertForbidden();
    });
});

describe('warehouses', function () {
    it('lists warehouses with search, status, type and parent filters', function () {
        $center = InventoryWarehouse::factory()->create(['name' => 'Central Hub', 'warehouse_code' => 'C-01']);
        InventoryWarehouse::factory()->projectStore($center)->create(['name' => 'Site Store', 'warehouse_code' => 'P-01']);
        InventoryWarehouse::factory()->inactive()->create(['warehouse_code' => 'I-01']);

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/warehouses')
            ->assertOk()
            ->assertJsonCount(3, 'data.warehouses')
            ->assertJsonCount(3, 'data.types');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/warehouses?search=Central')
            ->assertOk()
            ->assertJsonCount(1, 'data.warehouses')
            ->assertJsonPath('data.warehouses.0.warehouse_code', 'C-01');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/warehouses?warehouse_type=project_store')
            ->assertOk()
            ->assertJsonCount(1, 'data.warehouses')
            ->assertJsonPath('data.warehouses.0.warehouse_code', 'P-01');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson("/api/asset/warehouses?parent_id={$center->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.warehouses');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/warehouses?status=0')
            ->assertOk()
            ->assertJsonCount(1, 'data.warehouses')
            ->assertJsonPath('data.warehouses.0.warehouse_code', 'I-01');
    });

    it('lists only active warehouses as options', function () {
        InventoryWarehouse::factory()->create();
        InventoryWarehouse::factory()->inactive()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/warehouses/options')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    });

    it('shows a warehouse with its stock', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, $store, $item, 4);

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/warehouses/{$store->id}")
            ->assertOk()
            ->assertJsonPath('data.warehouse.id', $store->id)
            ->assertJsonPath('data.stocks.0.item_id', $item->item_id)
            ->assertJsonPath('data.stocks.0.quantity', 4);
    });

    it('validates warehouse create and update input', function () {
        $actor = adminUser();
        $center = InventoryWarehouse::factory()->create(['warehouse_code' => 'C-01']);
        $inactive = InventoryWarehouse::factory()->inactive()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/warehouses', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_code', 'name', 'warehouse_type'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/warehouses', [
                'warehouse_code' => 'C-01',
                'name' => 'Duplicate',
                'warehouse_type' => 'center',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_code'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/warehouses', [
                'warehouse_code' => 'X-01',
                'name' => 'Bad Type',
                'warehouse_type' => 'secret',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_type'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/warehouses', [
                'warehouse_code' => 'X-02',
                'name' => 'Child of inactive',
                'warehouse_type' => 'project_store',
                'parent_id' => $inactive->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/warehouses/{$center->id}", [
                'warehouse_code' => 'C-01',
                'name' => 'Central Hub',
                'warehouse_type' => 'center',
                'parent_id' => $center->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['parent_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/warehouses/{$center->id}", [
                'warehouse_code' => 'C-01',
                'name' => 'Central Hub',
                'warehouse_type' => 'center',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Central Hub');
    });

    it('refuses warehouse create and update without permission', function () {
        $warehouse = InventoryWarehouse::factory()->create();
        $actor = User::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/warehouses', [
                'warehouse_code' => 'X-01',
                'name' => 'Store',
                'warehouse_type' => 'center',
            ])
            ->assertForbidden();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/warehouses/{$warehouse->id}", [
                'warehouse_code' => $warehouse->warehouse_code,
                'name' => 'Store',
                'warehouse_type' => 'center',
            ])
            ->assertForbidden();
    });
});

describe('lookups', function () {
    it('requires quotation permission for the inventory units lookup', function () {
        InventoryUnit::factory()->create();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/asset/lookups/inventory-units')
            ->assertForbidden();

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/lookups/inventory-units')
            ->assertOk()
            ->assertJsonCount(1, 'data.units');
    });

    it('validates and filters the in-store serial lookup to usable units', function () {
        $actor = adminUser();
        $store = InventoryWarehouse::factory()->create();
        $otherStore = InventoryWarehouse::factory()->create();
        $item = ItemName::factory()->create();
        receiveIntoStore($actor, $store, $item, 4, ['SN-1', 'SN-2', 'SN-3', 'SN-4']);
        $serials = $item->serials()->orderBy('id')->get();
        $serials[1]->update(['status' => InventoryAsset::STATUS_DAMAGED]);
        $serials[2]->update(['status' => InventoryAsset::STATUS_ASSIGNED, 'current_employee_id' => Employee::factory()->create()->id]);
        $serials[3]->update(['status' => InventoryAsset::STATUS_IN_STOCK, 'current_warehouse_id' => $otherStore->id]);

        $this->actingAs($actor, 'sanctum')
            ->getJson('/api/asset/lookups/serials')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['warehouse_id', 'item_id'], 'data');

        $this->actingAs($actor, 'sanctum')
            ->getJson("/api/asset/lookups/serials?warehouse_id={$store->id}&item_id={$item->item_id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.serial_number', 'SN-1')
            ->assertJsonPath('data.1.status', InventoryAsset::STATUS_DAMAGED);
    });
});
