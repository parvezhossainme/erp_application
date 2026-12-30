<?php

namespace Database\Seeders;

use App\Models\InventoryUnit;
use App\Models\ItemCategory;
use App\Models\ItemName;
use App\Models\ItemSubCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

class ItemSeeder extends Seeder
{
    public function run(): void
    {
        // Use the first user as creator/updater (fallback to 1 if none)
        $userId = User::query()->value('id') ?? 1;

        $items = [
            [
                'category' => [
                    'icatg_name' => 'Electronics',
                    'icatg_code' => 'ELEC',
                ],
                'sub_category' => [
                    'iscatg_name' => 'Computers',
                    'iscatg_code' => 'COMP',
                ],
                'item' => [
                    'item_name' => 'Laptop',
                    'item_title' => 'Dell Latitude 5440 Laptop',
                    'item_code' => 'LAP001',
                    'itype_id' => 1, // Asset
                    'track_type' => 'serial',
                    'minimum_stock' => 2.000,
                ],
            ],
            [
                'category' => [
                    'icatg_name' => 'Office Supplies',
                    'icatg_code' => 'OFFS',
                ],
                'sub_category' => [
                    'iscatg_name' => 'Stationery',
                    'iscatg_code' => 'STAT',
                ],
                'item' => [
                    'item_name' => 'A4 Paper',
                    'item_title' => 'A4 Copier Paper 80 GSM (Ream)',
                    'item_code' => 'PAP001',
                    'itype_id' => 2, // Non-Asset
                    'track_type' => 'quantity',
                    'minimum_stock' => 50.000,
                ],
            ],
            [
                'category' => [
                    'icatg_name' => 'Tools',
                    'icatg_code' => 'TOOL',
                ],
                'sub_category' => [
                    'iscatg_name' => 'Hand Tools',
                    'iscatg_code' => 'HAND',
                ],
                'item' => [
                    'item_name' => 'Hammer',
                    'item_title' => 'Claw Hammer 500g',
                    'item_code' => 'HAM001',
                    'itype_id' => 1, // Asset
                    'track_type' => 'quantity',
                    'minimum_stock' => 5.000,
                ],
            ],
            [
                'category' => [
                    'icatg_name' => 'Safety',
                    'icatg_code' => 'SAFE',
                ],
                'sub_category' => [
                    'iscatg_name' => 'PPE',
                    'iscatg_code' => 'PPE',
                ],
                'item' => [
                    'item_name' => 'Safety Helmet',
                    'item_title' => 'Industrial Safety Helmet – Yellow',
                    'item_code' => 'HEL001',
                    'itype_id' => 2, // Non-Asset
                    'track_type' => 'quantity',
                    'minimum_stock' => 10.000,
                ],
            ],
        ];

        $unit = InventoryUnit::firstOrCreate(
            ['short_name' => 'PCS'],
            [
                'name' => 'Piece',
                'status' => true,
                'created_by' => $userId,
            ]
        );

        foreach ($items as $row) {
            $category = ItemCategory::firstOrCreate(
                ['icatg_code' => $row['category']['icatg_code']],
                [
                    'icatg_name' => $row['category']['icatg_name'],
                    'status' => true,
                    'create_by_id' => $userId,
                    'update_by_id' => null,
                ]
            );

            $subCategory = ItemSubCategory::firstOrCreate(
                [
                    'icatg_id' => $category->icatg_id,
                    'iscatg_code' => $row['sub_category']['iscatg_code'],
                ],
                [
                    'iscatg_name' => $row['sub_category']['iscatg_name'],
                    'status' => true,
                    'create_by_id' => $userId,
                    'update_by_id' => null,
                ]
            );

            ItemName::firstOrCreate(
                ['item_code' => $row['item']['item_code']],
                [
                    'iscatg_id' => $subCategory->iscatg_id,
                    'itype_id' => $row['item']['itype_id'],
                    'item_name' => $row['item']['item_name'],
                    'item_title' => $row['item']['item_title'],
                    'item_status' => true,
                    'create_by_id' => $userId,
                    'update_by_id' => null,
                    'unit_id' => $unit->id,
                    'track_type' => $row['item']['track_type'],
                    'minimum_stock' => $row['item']['minimum_stock'],
                ]
            );
        }

        $this->command?->info('Seeded 4 items with their categories, sub-categories, and units.');
    }
}
