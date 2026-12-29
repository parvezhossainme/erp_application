<?php

use App\Models\InventoryWarehouse;
use App\Models\ItemName;
use App\Models\ItemSubCategory;
use App\Models\User;

function itemNamePayload(ItemSubCategory $subCategory, array $overrides = []): array
{
    return array_merge([
        'icatg_id' => $subCategory->icatg_id,
        'iscatg_id' => $subCategory->iscatg_id,
        'itype_id' => ItemName::TYPE_ASSET,
        'item_name' => 'Office Chair',
        'item_title' => 'Revolving Office Chair',
        'item_code' => 'OC-01',
    ], $overrides);
}

describe('index', function () {
    it('returns 403 for a user without the item-names.view permission', function () {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/asset/item-names')
            ->assertStatus(403);
    });

    it('lists items with their category, sub category and type names', function () {
        $item = ItemName::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/item-names')
            ->assertOk()
            ->assertJsonCount(1, 'data.item_names')
            ->assertJsonPath('data.item_names.0.icatg_name', $item->category->icatg_name)
            ->assertJsonPath('data.item_names.0.iscatg_name', $item->subCategory->iscatg_name)
            ->assertJsonPath('data.item_names.0.itype_name', 'Asset')
            ->assertJsonCount(2, 'data.types');
    });

    it('filters items by type and status', function () {
        ItemName::factory()->create();
        ItemName::factory()->nonAsset()->create();
        ItemName::factory()->nonAsset()->inactive()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/item-names?itype_id=2')
            ->assertOk()
            ->assertJsonCount(2, 'data.item_names');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/item-names?itype_id=2&status=1')
            ->assertOk()
            ->assertJsonCount(1, 'data.item_names');
    });

    it('filters items by category, sub category and search text', function () {
        $item = ItemName::factory()->create(['item_name' => 'Office Chair', 'item_code' => 'OC-01']);
        $other = ItemName::factory()->create(['item_name' => 'Printer', 'item_code' => 'PR-01']);

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson("/api/asset/item-names?icatg_id={$item->subCategory->icatg_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.item_names')
            ->assertJsonPath('data.item_names.0.item_code', 'OC-01');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson("/api/asset/item-names?iscatg_id={$other->iscatg_id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.item_names')
            ->assertJsonPath('data.item_names.0.item_code', 'PR-01');

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson('/api/asset/item-names?search=Chair')
            ->assertOk()
            ->assertJsonCount(1, 'data.item_names')
            ->assertJsonPath('data.item_names.0.item_name', 'Office Chair');
    });

    it('shows an item with its relations', function () {
        $item = ItemName::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->getJson("/api/asset/item-names/{$item->item_id}")
            ->assertOk()
            ->assertJsonPath('data.item_id', $item->item_id)
            ->assertJsonPath('data.iscatg_name', $item->subCategory->iscatg_name);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson("/api/asset/item-names/{$item->item_id}")
            ->assertForbidden();
    });
});

describe('store', function () {
    it('validates required fields', function () {
        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/asset/item-names', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['icatg_id', 'iscatg_id', 'itype_id', 'item_name', 'item_title', 'item_code'], 'data');
    });

    it('creates an item and records the creator', function () {
        $actor = adminUser();
        $subCategory = ItemSubCategory::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory))
            ->assertStatus(201)
            ->assertJsonPath('data.item_name', 'Office Chair')
            ->assertJsonPath('data.item_status', true);

        $this->assertDatabaseHas('item_names', [
            'iscatg_id' => $subCategory->iscatg_id,
            'item_code' => 'OC-01',
            'itype_id' => ItemName::TYPE_ASSET,
            'create_by_id' => $actor->id,
        ]);
    });

    it('rejects a sub category that does not belong to the selected category', function () {
        $subCategory = ItemSubCategory::factory()->create();
        $otherSubCategory = ItemSubCategory::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory, ['iscatg_id' => $otherSubCategory->iscatg_id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['iscatg_id'], 'data');
    });

    it('rejects an inactive sub category', function () {
        $subCategory = ItemSubCategory::factory()->inactive()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['iscatg_id'], 'data');
    });

    it('rejects an unknown item type', function () {
        $subCategory = ItemSubCategory::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory, ['itype_id' => 3]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['itype_id'], 'data');
    });

    it('rejects a duplicate item code', function () {
        ItemName::factory()->create(['item_code' => 'OC-01']);
        $subCategory = ItemSubCategory::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['item_code'], 'data');
    });

    it('refuses creating an item without permission', function () {
        $subCategory = ItemSubCategory::factory()->create();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/asset/item-names', itemNamePayload($subCategory))
            ->assertForbidden();
    });
});

describe('update', function () {
    it('updates the item and records the updater', function () {
        $actor = adminUser();
        $item = ItemName::factory()->create();

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/item-names/{$item->item_id}", itemNamePayload($item->subCategory, [
                'item_name' => 'Renamed',
                'item_code' => $item->item_code,
                'itype_id' => ItemName::TYPE_NON_ASSET,
            ]))
            ->assertOk()
            ->assertJsonPath('data.item_name', 'Renamed')
            ->assertJsonPath('data.itype_name', 'Non-Asset');

        expect($item->refresh()->update_by_id)->toBe($actor->id);
    });

    it('validates update input and refuses without permission', function () {
        $item = ItemName::factory()->create();
        $other = ItemName::factory()->create(['item_code' => 'DUP-01']);

        $this->actingAs(adminUser(), 'sanctum')
            ->putJson("/api/asset/item-names/{$item->item_id}", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['icatg_id', 'iscatg_id', 'itype_id', 'item_name', 'item_title', 'item_code'], 'data');

        $this->actingAs(adminUser(), 'sanctum')
            ->putJson("/api/asset/item-names/{$item->item_id}", itemNamePayload($item->subCategory, [
                'item_code' => 'DUP-01',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['item_code'], 'data');

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->putJson("/api/asset/item-names/{$other->item_id}", itemNamePayload($other->subCategory, [
                'item_code' => $other->item_code,
            ]))
            ->assertForbidden();
    });

    it('always tracks an asset item by serial', function () {
        $item = ItemName::factory()->nonAsset()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->putJson("/api/asset/item-names/{$item->item_id}", itemNamePayload($item->subCategory, [
                'item_code' => $item->item_code,
                'itype_id' => ItemName::TYPE_ASSET,
                'track_type' => ItemName::TRACK_QUANTITY,
            ]))
            ->assertOk()
            ->assertJsonPath('data.track_type', ItemName::TRACK_SERIAL);
    });

    it('rejects changing the tracking type once the item has stock', function () {
        $actor = adminUser();
        $item = ItemName::factory()->nonAsset()->create();
        receiveIntoStore($actor, InventoryWarehouse::factory()->create(), $item, 2);

        $this->actingAs($actor, 'sanctum')
            ->putJson("/api/asset/item-names/{$item->item_id}", itemNamePayload($item->subCategory, [
                'item_code' => $item->item_code,
                'itype_id' => ItemName::TYPE_NON_ASSET,
                'track_type' => ItemName::TRACK_SERIAL,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['track_type'], 'data');
    });
});

describe('status', function () {
    it('deactivates an item', function () {
        $item = ItemName::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->patchJson("/api/asset/item-names/{$item->item_id}/status", ['status' => false])
            ->assertOk()
            ->assertJsonPath('data.item_status', false);

        expect($item->refresh()->item_status)->toBeFalse();
    });

    it('requires a status value', function () {
        $item = ItemName::factory()->create();

        $this->actingAs(adminUser(), 'sanctum')
            ->patchJson("/api/asset/item-names/{$item->item_id}/status", [])
            ->assertStatus(422);
    });
});
