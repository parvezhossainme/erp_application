<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\InventoryUnit;
use App\Models\InventoryWarehouse;
use App\Models\ItemCategory;
use App\Models\ItemName;
use App\Models\ItemSubCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Services\EmployeeService;
use App\Services\SupplierService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Master data for the Asset module: categories, sub-categories, items and the
 * store hierarchy. Existing rows are never overwritten, so it is safe to run
 * again after the demo has been seeded.
 *
 * Run through AssetDemoSeeder so an admin is authenticated.
 */
class AssetSetupSeeder extends Seeder
{
    public const MARKER = '[asset-demo]';

    /**
     * Older databases seeded Square Feet as SFT. InventoryUnitSeeder skips
     * that unit because its name is already taken, so the Asset catalogue
     * resolves these aliases to the unit that is already there.
     *
     * @var array<string, array<int, string>>
     */
    private const UNIT_ALIASES = [
        'pcs' => ['pc', 'piece', 'pieces', 'nos', 'number'],
        'pair' => ['pr'],
        'set' => ['sets'],
        'box' => ['bx'],
        'pkt' => ['packet', 'pack', 'packets'],
        'bag' => ['sack', 'bags'],
        'roll' => ['rl', 'rolls'],
        'kg' => ['kgs', 'kilogram', 'kilograms'],
        'ltr' => ['lt', 'liter', 'litre', 'liters', 'litres'],
        'ft' => ['feet', 'foot'],
        'm' => ['mtr', 'meter', 'metre', 'meters', 'metres'],
        'sqft' => ['sft', 'squarefeet', 'squarefoot', 'squareft'],
        'cft' => ['cubicfeet', 'cubicfoot', 'cubicft'],
    ];

    /**
     * @return array<int, array{code: string, name: string, subs: array<int, array{code: string, name: string}>}>
     */
    public static function categories(): array
    {
        return [
            ['code' => 'ITEQ', 'name' => 'IT Equipment', 'subs' => [
                ['code' => 'COMP', 'name' => 'Computers'],
                ['code' => 'PERI', 'name' => 'Peripherals'],
                ['code' => 'NETW', 'name' => 'Networking'],
            ]],
            ['code' => 'OFRN', 'name' => 'Office Furniture', 'subs' => [
                ['code' => 'DESK', 'name' => 'Desks & Tables'],
                ['code' => 'SEAT', 'name' => 'Seating'],
                ['code' => 'STOR', 'name' => 'Storage Cabinets'],
            ]],
            ['code' => 'ELEQ', 'name' => 'Electrical Equipment', 'subs' => [
                ['code' => 'COOL', 'name' => 'Cooling & Fans'],
                ['code' => 'PWRB', 'name' => 'Power Backup'],
                ['code' => 'LITE', 'name' => 'Lighting'],
            ]],
            ['code' => 'PTLS', 'name' => 'Power Tools', 'subs' => [
                ['code' => 'DRIL', 'name' => 'Drilling'],
                ['code' => 'CUTT', 'name' => 'Cutting & Grinding'],
                ['code' => 'WELD', 'name' => 'Welding'],
            ]],
            ['code' => 'HTLS', 'name' => 'Hand Tools', 'subs' => [
                ['code' => 'KIT', 'name' => 'Tool Kits'],
                ['code' => 'LADR', 'name' => 'Ladders'],
            ]],
            ['code' => 'SAFE', 'name' => 'Safety Equipment', 'subs' => [
                ['code' => 'PPE', 'name' => 'Personal Protection'],
                ['code' => 'FIRE', 'name' => 'Fire Safety'],
                ['code' => 'FALL', 'name' => 'Fall Protection'],
            ]],
            ['code' => 'MEAS', 'name' => 'Measuring Instruments', 'subs' => [
                ['code' => 'SURV', 'name' => 'Survey'],
                ['code' => 'TEST', 'name' => 'Testing'],
                ['code' => 'GAGE', 'name' => 'Gauges'],
            ]],
            ['code' => 'MATL', 'name' => 'Construction Materials', 'subs' => [
                ['code' => 'CEMT', 'name' => 'Cement'],
                ['code' => 'STEL', 'name' => 'Reinforcement'],
                ['code' => 'MASN', 'name' => 'Masonry'],
                ['code' => 'FINI', 'name' => 'Finishes'],
                ['code' => 'PLMB', 'name' => 'Plumbing'],
                ['code' => 'ELMT', 'name' => 'Electrical Materials'],
            ]],
            ['code' => 'CONS', 'name' => 'Consumables & Stationery', 'subs' => [
                ['code' => 'STAT', 'name' => 'Stationery'],
                ['code' => 'CLEA', 'name' => 'Cleaning Supplies'],
                ['code' => 'CANT', 'name' => 'Canteen'],
            ]],
        ];
    }

    /**
     * The demo catalogue. `price` is the usual purchase unit price, used by
     * AssetProcurementSeeder for purchase order lines.
     *
     * @return array<int, array{cat: string, sub: string, type: int, name: string, title: string, code: string, unit: string, min: float, price: float}>
     */
    public static function catalog(): array
    {
        $asset = ItemName::TYPE_ASSET;
        $nonAsset = ItemName::TYPE_NON_ASSET;

        return [
            // IT equipment
            ['cat' => 'ITEQ', 'sub' => 'COMP', 'type' => $asset, 'name' => 'Laptop', 'title' => 'Dell Latitude 5440 Business Laptop', 'code' => 'ADLAP001', 'unit' => 'pcs', 'min' => 2, 'price' => 98000],
            ['cat' => 'ITEQ', 'sub' => 'COMP', 'type' => $asset, 'name' => 'Desktop Workstation', 'title' => 'HP ProDesk Desktop Workstation', 'code' => 'ADDSK001', 'unit' => 'pcs', 'min' => 1, 'price' => 72000],
            ['cat' => 'ITEQ', 'sub' => 'COMP', 'type' => $asset, 'name' => 'Tablet', 'title' => 'Samsung Galaxy Tab A9 Tablet', 'code' => 'ADTAB001', 'unit' => 'pcs', 'min' => 1, 'price' => 32000],
            ['cat' => 'ITEQ', 'sub' => 'PERI', 'type' => $asset, 'name' => 'Laser Printer', 'title' => 'HP LaserJet Pro M404dn Printer', 'code' => 'ADPRI001', 'unit' => 'pcs', 'min' => 1, 'price' => 38000],
            ['cat' => 'ITEQ', 'sub' => 'PERI', 'type' => $asset, 'name' => 'Document Scanner', 'title' => 'Canon DR-C230 Document Scanner', 'code' => 'ADSCN001', 'unit' => 'pcs', 'min' => 1, 'price' => 45000],
            ['cat' => 'ITEQ', 'sub' => 'PERI', 'type' => $asset, 'name' => 'Projector', 'title' => 'Epson EB-X49 Multimedia Projector', 'code' => 'ADPRJ001', 'unit' => 'pcs', 'min' => 1, 'price' => 65000],
            ['cat' => 'ITEQ', 'sub' => 'NETW', 'type' => $asset, 'name' => 'Wi-Fi Router', 'title' => 'TP-Link Archer AX55 Wi-Fi Router', 'code' => 'ADRTR001', 'unit' => 'pcs', 'min' => 2, 'price' => 12500],

            // Office furniture
            ['cat' => 'OFRN', 'sub' => 'DESK', 'type' => $asset, 'name' => 'Executive Desk', 'title' => 'Executive Office Desk 6 ft', 'code' => 'AODSK001', 'unit' => 'pcs', 'min' => 1, 'price' => 42000],
            ['cat' => 'OFRN', 'sub' => 'DESK', 'type' => $asset, 'name' => 'Workstation Table', 'title' => 'Workstation Table 4 ft', 'code' => 'AOTBL001', 'unit' => 'pcs', 'min' => 2, 'price' => 18000],
            ['cat' => 'OFRN', 'sub' => 'SEAT', 'type' => $asset, 'name' => 'Ergonomic Office Chair', 'title' => 'Ergonomic Mesh Office Chair', 'code' => 'AOCHR001', 'unit' => 'pcs', 'min' => 2, 'price' => 15500],
            ['cat' => 'OFRN', 'sub' => 'SEAT', 'type' => $asset, 'name' => 'Visitor Chair', 'title' => 'Mesh Back Visitor Chair', 'code' => 'AOVCHR01', 'unit' => 'pcs', 'min' => 2, 'price' => 6500],
            ['cat' => 'OFRN', 'sub' => 'SEAT', 'type' => $asset, 'name' => 'Conference Sofa', 'title' => 'Three Seater Conference Sofa', 'code' => 'AOSFA001', 'unit' => 'pcs', 'min' => 1, 'price' => 48000],
            ['cat' => 'OFRN', 'sub' => 'STOR', 'type' => $asset, 'name' => 'Steel Almirah', 'title' => 'Four Door Steel Almirah', 'code' => 'AOALM001', 'unit' => 'pcs', 'min' => 1, 'price' => 36000],
            ['cat' => 'OFRN', 'sub' => 'STOR', 'type' => $asset, 'name' => 'Filing Cabinet', 'title' => 'Four Drawer Steel Filing Cabinet', 'code' => 'AOFIL001', 'unit' => 'pcs', 'min' => 1, 'price' => 22000],
            ['cat' => 'OFRN', 'sub' => 'STOR', 'type' => $asset, 'name' => 'Book Shelf', 'title' => 'Five Tier Wooden Book Shelf', 'code' => 'AOBKS001', 'unit' => 'pcs', 'min' => 1, 'price' => 12000],

            // Electrical equipment
            ['cat' => 'ELEQ', 'sub' => 'COOL', 'type' => $asset, 'name' => 'Split Air Conditioner', 'title' => 'Split Air Conditioner 1.5 Ton', 'code' => 'AESAC001', 'unit' => 'pcs', 'min' => 1, 'price' => 78000],
            ['cat' => 'ELEQ', 'sub' => 'COOL', 'type' => $asset, 'name' => 'Ceiling Fan', 'title' => 'Ceiling Fan 56 Inch', 'code' => 'AEFAN001', 'unit' => 'pcs', 'min' => 2, 'price' => 6800],
            ['cat' => 'ELEQ', 'sub' => 'PWRB', 'type' => $asset, 'name' => 'Diesel Generator', 'title' => 'Diesel Generator 25 kVA', 'code' => 'AEGEN001', 'unit' => 'pcs', 'min' => 1, 'price' => 450000],
            ['cat' => 'ELEQ', 'sub' => 'PWRB', 'type' => $asset, 'name' => 'Voltage Stabilizer', 'title' => 'Voltage Stabilizer 5 kVA', 'code' => 'AESTB001', 'unit' => 'pcs', 'min' => 2, 'price' => 12000],
            ['cat' => 'ELEQ', 'sub' => 'LITE', 'type' => $nonAsset, 'name' => 'LED Panel Light', 'title' => 'LED Panel Light 2x2 ft', 'code' => 'AELED001', 'unit' => 'pcs', 'min' => 10, 'price' => 2200],
            ['cat' => 'ELEQ', 'sub' => 'LITE', 'type' => $nonAsset, 'name' => 'Flood Light', 'title' => 'LED Flood Light 100W', 'code' => 'AEFLD001', 'unit' => 'pcs', 'min' => 6, 'price' => 3800],

            // Power tools
            ['cat' => 'PTLS', 'sub' => 'DRIL', 'type' => $asset, 'name' => 'Hammer Drill', 'title' => 'Bosch Hammer Drill 13mm', 'code' => 'APDRL001', 'unit' => 'pcs', 'min' => 1, 'price' => 18500],
            ['cat' => 'PTLS', 'sub' => 'DRIL', 'type' => $asset, 'name' => 'Impact Driver', 'title' => 'Cordless Impact Driver 18V', 'code' => 'APIMP001', 'unit' => 'pcs', 'min' => 1, 'price' => 26000],
            ['cat' => 'PTLS', 'sub' => 'CUTT', 'type' => $asset, 'name' => 'Angle Grinder', 'title' => 'Angle Grinder 4 Inch', 'code' => 'APGRD001', 'unit' => 'pcs', 'min' => 1, 'price' => 9500],
            ['cat' => 'PTLS', 'sub' => 'CUTT', 'type' => $asset, 'name' => 'Circular Saw', 'title' => 'Circular Saw 7 Inch', 'code' => 'APSAW001', 'unit' => 'pcs', 'min' => 1, 'price' => 22000],
            ['cat' => 'PTLS', 'sub' => 'WELD', 'type' => $asset, 'name' => 'Welding Machine', 'title' => 'Arc Welding Machine 200A', 'code' => 'APWLD001', 'unit' => 'pcs', 'min' => 1, 'price' => 42000],

            // Hand tools
            ['cat' => 'HTLS', 'sub' => 'KIT', 'type' => $asset, 'name' => 'Tool Kit Set', 'title' => 'Mechanic Tool Kit Set 108 pcs', 'code' => 'AHTKS001', 'unit' => 'set', 'min' => 1, 'price' => 24000],
            ['cat' => 'HTLS', 'sub' => 'KIT', 'type' => $nonAsset, 'name' => 'Pipe Wrench', 'title' => 'Heavy Duty Pipe Wrench 18 Inch', 'code' => 'AHTWR001', 'unit' => 'pcs', 'min' => 2, 'price' => 1650],
            ['cat' => 'HTLS', 'sub' => 'LADR', 'type' => $asset, 'name' => 'Extension Ladder', 'title' => 'Aluminium Extension Ladder 20 ft', 'code' => 'AHLAD001', 'unit' => 'pcs', 'min' => 1, 'price' => 18000],
            ['cat' => 'HTLS', 'sub' => 'LADR', 'type' => $asset, 'name' => 'Step Ladder', 'title' => 'Aluminium Step Ladder 8 ft', 'code' => 'AHLAD002', 'unit' => 'pcs', 'min' => 1, 'price' => 7500],

            // Safety equipment
            ['cat' => 'SAFE', 'sub' => 'PPE', 'type' => $nonAsset, 'name' => 'Safety Helmet', 'title' => 'Industrial Safety Helmet Yellow', 'code' => 'ASHEL001', 'unit' => 'pcs', 'min' => 20, 'price' => 650],
            ['cat' => 'SAFE', 'sub' => 'PPE', 'type' => $nonAsset, 'name' => 'Safety Goggles', 'title' => 'Clear Polycarbonate Safety Goggles', 'code' => 'ASGOG001', 'unit' => 'pcs', 'min' => 20, 'price' => 320],
            ['cat' => 'SAFE', 'sub' => 'PPE', 'type' => $nonAsset, 'name' => 'Reflective Safety Vest', 'title' => 'Reflective Safety Vest Orange', 'code' => 'ASVST001', 'unit' => 'pcs', 'min' => 20, 'price' => 380],
            ['cat' => 'SAFE', 'sub' => 'PPE', 'type' => $nonAsset, 'name' => 'Safety Shoes', 'title' => 'Steel Toe Safety Shoes', 'code' => 'ASSHO001', 'unit' => 'pair', 'min' => 10, 'price' => 2200],
            ['cat' => 'SAFE', 'sub' => 'FIRE', 'type' => $asset, 'name' => 'Fire Extinguisher', 'title' => 'ABC Dry Powder Fire Extinguisher 6kg', 'code' => 'ASFEX001', 'unit' => 'pcs', 'min' => 2, 'price' => 5800],
            ['cat' => 'SAFE', 'sub' => 'FIRE', 'type' => $nonAsset, 'name' => 'Smoke Detector', 'title' => 'Photoelectric Smoke Detector', 'code' => 'ASFSD001', 'unit' => 'pcs', 'min' => 5, 'price' => 1800],
            ['cat' => 'SAFE', 'sub' => 'FALL', 'type' => $nonAsset, 'name' => 'Safety Harness', 'title' => 'Full Body Safety Harness', 'code' => 'ASHRN001', 'unit' => 'pcs', 'min' => 5, 'price' => 3200],

            // Measuring instruments
            ['cat' => 'MEAS', 'sub' => 'SURV', 'type' => $asset, 'name' => 'Total Station', 'title' => 'Leica TS07 Total Station', 'code' => 'AMTST001', 'unit' => 'pcs', 'min' => 2, 'price' => 680000],
            ['cat' => 'MEAS', 'sub' => 'SURV', 'type' => $asset, 'name' => 'Auto Level', 'title' => 'Auto Level 32x Magnification', 'code' => 'AMALV001', 'unit' => 'pcs', 'min' => 1, 'price' => 85000],
            ['cat' => 'MEAS', 'sub' => 'TEST', 'type' => $asset, 'name' => 'Digital Multimeter', 'title' => 'Fluke 117 Digital Multimeter', 'code' => 'AMMUL001', 'unit' => 'pcs', 'min' => 2, 'price' => 28000],
            ['cat' => 'MEAS', 'sub' => 'TEST', 'type' => $asset, 'name' => 'Clamp Meter', 'title' => 'Digital Clamp Meter 600A', 'code' => 'AMCLM001', 'unit' => 'pcs', 'min' => 1, 'price' => 14500],
            ['cat' => 'MEAS', 'sub' => 'GAGE', 'type' => $asset, 'name' => 'Laser Distance Meter', 'title' => 'Laser Distance Meter 100m', 'code' => 'AMLDM001', 'unit' => 'pcs', 'min' => 1, 'price' => 9500],
            ['cat' => 'MEAS', 'sub' => 'GAGE', 'type' => $nonAsset, 'name' => 'Vernier Caliper', 'title' => 'Stainless Steel Vernier Caliper 200mm', 'code' => 'AMVCL001', 'unit' => 'pcs', 'min' => 2, 'price' => 1850],

            // Construction materials
            ['cat' => 'MATL', 'sub' => 'CEMT', 'type' => $nonAsset, 'name' => 'Portland Cement', 'title' => 'Portland Cement 50kg Bag', 'code' => 'AMCEM001', 'unit' => 'bag', 'min' => 100, 'price' => 580],
            ['cat' => 'MATL', 'sub' => 'STEL', 'type' => $nonAsset, 'name' => 'Steel Rebar 12mm', 'title' => 'Deformed Steel Rebar 12mm', 'code' => 'AMREB001', 'unit' => 'kg', 'min' => 500, 'price' => 92],
            ['cat' => 'MATL', 'sub' => 'STEL', 'type' => $nonAsset, 'name' => 'Binding Wire', 'title' => 'GI Binding Wire 20 SWG', 'code' => 'AMBWR001', 'unit' => 'kg', 'min' => 50, 'price' => 145],
            ['cat' => 'MATL', 'sub' => 'MASN', 'type' => $nonAsset, 'name' => 'Red Clay Brick', 'title' => 'First Class Red Clay Brick', 'code' => 'AMBRK001', 'unit' => 'pcs', 'min' => 500, 'price' => 16],
            ['cat' => 'MATL', 'sub' => 'MASN', 'type' => $nonAsset, 'name' => 'Concrete Block', 'title' => 'Hollow Concrete Block 20cm', 'code' => 'AMBLK001', 'unit' => 'pcs', 'min' => 200, 'price' => 65],
            ['cat' => 'MATL', 'sub' => 'MASN', 'type' => $nonAsset, 'name' => 'Plaster Sand', 'title' => 'Clean River Plaster Sand', 'code' => 'AMSND001', 'unit' => 'cft', 'min' => 100, 'price' => 55],
            ['cat' => 'MATL', 'sub' => 'FINI', 'type' => $nonAsset, 'name' => 'Wall Putty', 'title' => 'White Cement Wall Putty 20kg Bag', 'code' => 'AMPUT001', 'unit' => 'bag', 'min' => 20, 'price' => 1250],
            ['cat' => 'MATL', 'sub' => 'FINI', 'type' => $nonAsset, 'name' => 'Interior Paint', 'title' => 'Interior Emulsion Paint', 'code' => 'AMPNT001', 'unit' => 'ltr', 'min' => 20, 'price' => 420],
            ['cat' => 'MATL', 'sub' => 'FINI', 'type' => $nonAsset, 'name' => 'Ceramic Floor Tile', 'title' => 'Ceramic Floor Tile 600x600mm', 'code' => 'AMTIL001', 'unit' => 'sqft', 'min' => 200, 'price' => 145],
            ['cat' => 'MATL', 'sub' => 'PLMB', 'type' => $nonAsset, 'name' => 'PVC Pipe', 'title' => 'PVC Pipe 4 Inch', 'code' => 'AMPVC001', 'unit' => 'ft', 'min' => 100, 'price' => 310],
            ['cat' => 'MATL', 'sub' => 'PLMB', 'type' => $nonAsset, 'name' => 'Water Tap', 'title' => 'Brass Water Tap', 'code' => 'AMTAP001', 'unit' => 'pcs', 'min' => 10, 'price' => 1750],
            ['cat' => 'MATL', 'sub' => 'PLMB', 'type' => $nonAsset, 'name' => 'PPR Pipe', 'title' => 'PPR Pipe 1 Inch', 'code' => 'AMPPR001', 'unit' => 'ft', 'min' => 100, 'price' => 190],
            ['cat' => 'MATL', 'sub' => 'ELMT', 'type' => $nonAsset, 'name' => 'Electrical Cable', 'title' => 'Electrical Cable 2.5mm', 'code' => 'AMCAB001', 'unit' => 'm', 'min' => 200, 'price' => 58],
            ['cat' => 'MATL', 'sub' => 'ELMT', 'type' => $nonAsset, 'name' => 'Circuit Breaker', 'title' => 'Miniature Circuit Breaker 32A', 'code' => 'AMCBR001', 'unit' => 'pcs', 'min' => 10, 'price' => 720],

            // Consumables & stationery
            ['cat' => 'CONS', 'sub' => 'STAT', 'type' => $nonAsset, 'name' => 'A4 Copier Paper', 'title' => 'A4 Copier Paper 80 GSM', 'code' => 'ACAPR001', 'unit' => 'pkt', 'min' => 30, 'price' => 620],
            ['cat' => 'CONS', 'sub' => 'STAT', 'type' => $nonAsset, 'name' => 'Ball Pen', 'title' => 'Ball Pen Blue', 'code' => 'ACBPN001', 'unit' => 'box', 'min' => 10, 'price' => 360],
            ['cat' => 'CONS', 'sub' => 'STAT', 'type' => $nonAsset, 'name' => 'Toner Cartridge', 'title' => 'HP 85A Black Toner Cartridge', 'code' => 'ACTNR001', 'unit' => 'pcs', 'min' => 3, 'price' => 8500],
            ['cat' => 'CONS', 'sub' => 'CLEA', 'type' => $nonAsset, 'name' => 'Floor Cleaner', 'title' => 'Floor Cleaner Liquid 5L', 'code' => 'ACCLN001', 'unit' => 'ltr', 'min' => 20, 'price' => 480],
            ['cat' => 'CONS', 'sub' => 'CLEA', 'type' => $nonAsset, 'name' => 'Garbage Bag', 'title' => 'Garbage Bag 30x40 Inch', 'code' => 'ACGBG001', 'unit' => 'roll', 'min' => 10, 'price' => 240],
            ['cat' => 'CONS', 'sub' => 'CLEA', 'type' => $nonAsset, 'name' => 'Liquid Hand Wash', 'title' => 'Liquid Hand Wash 500ml', 'code' => 'ACHWS001', 'unit' => 'ltr', 'min' => 10, 'price' => 350],
            ['cat' => 'CONS', 'sub' => 'CANT', 'type' => $nonAsset, 'name' => 'Tea Dust', 'title' => 'Tea Dust 1kg', 'code' => 'ACTEA001', 'unit' => 'kg', 'min' => 10, 'price' => 720],
            ['cat' => 'CONS', 'sub' => 'CANT', 'type' => $nonAsset, 'name' => 'Instant Coffee', 'title' => 'Instant Coffee 500g', 'code' => 'ACCAF001', 'unit' => 'kg', 'min' => 5, 'price' => 1600],
            ['cat' => 'CONS', 'sub' => 'CANT', 'type' => $nonAsset, 'name' => 'Paper Cup', 'title' => 'Paper Cup 200ml', 'code' => 'ACCUP001', 'unit' => 'pkt', 'min' => 20, 'price' => 180],
            ['cat' => 'CONS', 'sub' => 'CANT', 'type' => $nonAsset, 'name' => 'Sugar', 'title' => 'White Sugar', 'code' => 'ACSGR001', 'unit' => 'kg', 'min' => 20, 'price' => 135],
        ];
    }

    /**
     * @return array<int, array{code: string, name: string, type: string, parent: ?string, address: string, manager: int}>
     */
    public static function warehouses(): array
    {
        return [
            ['code' => 'ADEMO-WH-CENTRAL', 'name' => 'Central Store', 'type' => InventoryWarehouse::TYPE_CENTER, 'parent' => null, 'address' => 'Tejgaon Industrial Area, Dhaka', 'manager' => 0],
            ['code' => 'ADEMO-WH-DHK', 'name' => 'Dhaka Zonal Store', 'type' => InventoryWarehouse::TYPE_ZONAL, 'parent' => 'ADEMO-WH-CENTRAL', 'address' => 'Mirpur, Dhaka', 'manager' => 1],
            ['code' => 'ADEMO-WH-CTG', 'name' => 'Chattogram Zonal Store', 'type' => InventoryWarehouse::TYPE_ZONAL, 'parent' => 'ADEMO-WH-CENTRAL', 'address' => 'Nasirabad, Chattogram', 'manager' => 2],
            ['code' => 'ADEMO-WH-GUL', 'name' => 'Gulshan Project Store', 'type' => InventoryWarehouse::TYPE_PROJECT_STORE, 'parent' => 'ADEMO-WH-DHK', 'address' => 'Gulshan-2, Dhaka', 'manager' => 3],
            ['code' => 'ADEMO-WH-UTT', 'name' => 'Uttara Project Store', 'type' => InventoryWarehouse::TYPE_PROJECT_STORE, 'parent' => 'ADEMO-WH-DHK', 'address' => 'Sector 7, Uttara, Dhaka', 'manager' => 4],
            ['code' => 'ADEMO-WH-AGR', 'name' => 'Agrabad Project Store', 'type' => InventoryWarehouse::TYPE_PROJECT_STORE, 'parent' => 'ADEMO-WH-CTG', 'address' => 'Agrabad, Chattogram', 'manager' => 5],
        ];
    }

    public function run(): void
    {
        $this->call(InventoryUnitSeeder::class);

        $userId = Auth::id() ?? User::query()->oldest('id')->value('id');

        if (! $userId) {
            throw new RuntimeException('AssetSetupSeeder needs an authenticated user or at least one user row.');
        }

        $categories = [];
        $subCategories = [];

        foreach (self::categories() as $categoryRow) {
            $category = ItemCategory::firstOrCreate(
                ['icatg_code' => $categoryRow['code']],
                [
                    'icatg_name' => $categoryRow['name'],
                    'status' => true,
                    'create_by_id' => $userId,
                ],
            );

            $categories[$categoryRow['code']] = $category;

            foreach ($categoryRow['subs'] as $subRow) {
                $subCategory = ItemSubCategory::firstOrCreate(
                    ['icatg_id' => $category->icatg_id, 'iscatg_code' => $subRow['code']],
                    [
                        'iscatg_name' => $subRow['name'],
                        'status' => true,
                        'create_by_id' => $userId,
                    ],
                );

                $subCategories[$categoryRow['code'].'.'.$subRow['code']] = $subCategory;
            }
        }

        $unitsByShortName = [];
        $unitsByName = [];

        foreach (InventoryUnit::query()->get() as $unit) {
            $unitsByShortName[self::normaliseUnitKey($unit->short_name)] = $unit;
            $unitsByName[self::normaliseUnitKey($unit->name)] = $unit;
        }

        foreach (self::catalog() as $row) {
            if (ItemName::query()->where('item_code', $row['code'])->exists()) {
                continue;
            }

            $unit = $this->resolveUnit($row['unit'], $unitsByShortName, $unitsByName);

            if (! $unit) {
                throw new RuntimeException("Unit {$row['unit']} is missing for {$row['code']}.");
            }

            $category = $categories[$row['cat']] ?? null;
            $subCategory = $subCategories[$row['cat'].'.'.$row['sub']] ?? null;

            if (! $category || ! $subCategory) {
                throw new RuntimeException("Category or sub-category is missing for {$row['code']}.");
            }

            ItemName::create([
                'iscatg_id' => $subCategory->iscatg_id,
                'itype_id' => $row['type'],
                'item_name' => $row['name'],
                'item_title' => $row['title'],
                'item_code' => $row['code'],
                'unit_id' => $unit->id,
                'track_type' => $row['type'] === ItemName::TYPE_ASSET ? ItemName::TRACK_SERIAL : ItemName::TRACK_QUANTITY,
                'minimum_stock' => $row['min'],
                'item_status' => true,
                'create_by_id' => $userId,
            ]);
        }

        $this->seedFallbackSuppliers();
        $employees = $this->seedFallbackEmployees();

        $warehouses = [];

        foreach (self::warehouses() as $row) {
            $warehouse = InventoryWarehouse::firstOrCreate(
                ['warehouse_code' => $row['code']],
                [
                    'name' => $row['name'],
                    'warehouse_type' => $row['type'],
                    'parent_id' => $row['parent'] ? ($warehouses[$row['parent']]->id ?? null) : null,
                    'manager_employee_id' => $employees->get($row['manager'])?->id,
                    'address' => $row['address'],
                    'status' => true,
                    'created_by' => $userId,
                ],
            );

            $warehouses[$row['code']] = $warehouse;
        }
    }

    /**
     * @param  array<string, InventoryUnit>  $unitsByShortName
     * @param  array<string, InventoryUnit>  $unitsByName
     */
    private function resolveUnit(string $expected, array $unitsByShortName, array $unitsByName): ?InventoryUnit
    {
        $key = self::normaliseUnitKey($expected);

        if (isset($unitsByShortName[$key])) {
            return $unitsByShortName[$key];
        }

        if (isset($unitsByName[$key])) {
            return $unitsByName[$key];
        }

        foreach (self::UNIT_ALIASES[$key] ?? [] as $alias) {
            $aliasKey = self::normaliseUnitKey($alias);

            if (isset($unitsByShortName[$aliasKey])) {
                return $unitsByShortName[$aliasKey];
            }

            if (isset($unitsByName[$aliasKey])) {
                return $unitsByName[$aliasKey];
            }
        }

        return null;
    }

    private static function normaliseUnitKey(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]+/', '', strtolower($value));
    }

    private function seedFallbackSuppliers(): void
    {
        if (Supplier::query()->exists()) {
            return;
        }

        $service = app(SupplierService::class);

        $suppliers = [
            ['Bengal IT & Office Solutions', 'Bengal IT', 'info@bengal-it.demo', 'Tejgaon, Dhaka'],
            ['Dhaka Furniture Mart', 'Dhaka Furniture', 'sales@dhaka-furniture.demo', 'Khatunganj, Chattogram'],
            ['Meghna Safety & Tools', 'Meghna Safety', 'orders@meghna-safety.demo', 'Narayanganj, Dhaka'],
            ['Padma Construction Supplies', 'Padma Supplies', 'desk@padma-supplies.demo', 'Keraniganj, Dhaka'],
        ];

        foreach ($suppliers as $index => [$name, $contact, $email, $address]) {
            $supplier = $service->create([
                'name' => $name,
                'email' => $email,
                'phone' => '0175500'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'address' => $address,
                'payment_term' => 30,
                'contact_person' => $contact,
                'contact_person_phone' => '0185500'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
            ]);
            $service->approve($supplier);
        }
    }

    /**
     * @return Collection<int, Employee>
     */
    private function seedFallbackEmployees(): Collection
    {
        $existing = Employee::query()->where('status', 'Active')->orderBy('id')->get();

        if ($existing->isNotEmpty()) {
            return $existing->values();
        }

        $department = Department::firstOrCreate(
            ['name' => 'Store & Inventory'],
            ['description' => 'Store and inventory management', 'status' => true],
        );

        $designations = [
            'Storekeeper' => Designation::firstOrCreate(['name' => 'Storekeeper'], ['description' => 'Storekeeper', 'status' => true]),
            'Project Engineer' => Designation::firstOrCreate(['name' => 'Project Engineer'], ['description' => 'Project Engineer', 'status' => true]),
            'Site Supervisor' => Designation::firstOrCreate(['name' => 'Site Supervisor'], ['description' => 'Site Supervisor', 'status' => true]),
            'Admin Officer' => Designation::firstOrCreate(['name' => 'Admin Officer'], ['description' => 'Admin Officer', 'status' => true]),
        ];

        $people = [
            ['ADEMO-EMP-001', 'Md. Rafiqul Islam', 'Storekeeper', 'Store & Inventory'],
            ['ADEMO-EMP-002', 'Shahidul Alam', 'Storekeeper', 'Store & Inventory'],
            ['ADEMO-EMP-003', 'Farzana Rahman', 'Project Engineer', 'Store & Inventory'],
            ['ADEMO-EMP-004', 'Kamal Hossain', 'Site Supervisor', 'Store & Inventory'],
            ['ADEMO-EMP-005', 'Nasir Uddin', 'Storekeeper', 'Store & Inventory'],
            ['ADEMO-EMP-006', 'Salma Akter', 'Admin Officer', 'Store & Inventory'],
        ];

        $service = app(EmployeeService::class);
        $employees = collect();

        foreach ($people as $index => [$code, $name, $designation, $departmentName]) {
            $employeeDepartment = Department::firstOrCreate(
                ['name' => $departmentName],
                ['description' => $departmentName.' department', 'status' => true],
            );

            $employees->push($service->create([
                'employee_code' => $code,
                'name' => $name,
                'father_name' => 'Md. Abdul '.explode(' ', $name)[1],
                'date_of_birth' => '1988-01-'.str_pad((string) ($index + 10), 2, '0', STR_PAD_LEFT),
                'gender' => $index % 2 === 0 ? 'Male' : 'Female',
                'phone' => '0171200'.str_pad((string) ($index + 1), 4, '0', STR_PAD_LEFT),
                'email' => strtolower(str_replace([' ', '.'], ['', '.'], $name)).'@asset-demo.example.com',
                'address' => 'House '.(10 + $index).', Road '.($index + 1).', Dhaka',
                'joining_date' => '2021-0'.(($index % 9) + 1).'-01',
                'department_id' => $employeeDepartment->id,
                'designation_id' => $designations[$designation]->id,
                'employment_type' => 'Permanent',
                'status' => 'Active',
                'detail' => [
                    'national_id' => '1990'.str_pad((string) (1234567 + $index), 8, '0', STR_PAD_LEFT),
                    'marital_status' => $index % 2 === 0 ? 'Married' : 'Single',
                    'blood_group' => ['A+', 'B+', 'O+', 'AB+', 'O-', 'A-'][$index],
                    'permanent_address' => 'Village '.(5 + $index).', Gazipur',
                    'payment_method' => 'Cash',
                ],
                'bank' => [],
            ]));
        }

        return $employees;
    }
}
