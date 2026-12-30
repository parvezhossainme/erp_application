<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class WorkOrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = Customer::query()
            ->whereIn('email', ['info1@abccorp.com', 'contact3@xyze.com'])
            ->get()
            ->keyBy('email');

        $first = $customers->get('info1@abccorp.com') ?? Customer::query()->orderBy('id')->first();

        if (! $first) {
            $this->command?->warn('Skipping WorkOrderSeeder: no customers found. Run CustomerSeeder first.');

            return;
        }

        $second = $customers->get('contact3@xyze.com')
            ?? Customer::query()->whereKeyNot($first->id)->orderBy('id')->first()
            ?? $first;

        $workOrders = [
            [
                'customer_id' => $first->id,
                'work_title' => 'Software Development Project',
                'work_order_no' => 'WO-2026-001',
                'issue_date' => Carbon::now()->subDays(5)->toDateString(),
                'total_amount' => 50000.00,
                'retention_percent' => 5.00,
                'deliver_date' => Carbon::now()->addDays(25)->toDateString(),
                'status' => 'Pending',
            ],
            [
                'customer_id' => $second->id,
                'work_title' => 'Web Redesign & Maintenance',
                'work_order_no' => 'WO-2026-002',
                'issue_date' => Carbon::now()->subDays(2)->toDateString(),
                'total_amount' => 25000.50,
                'retention_percent' => 0.00,
                'deliver_date' => Carbon::now()->addDays(15)->toDateString(),
                'status' => 'Pending',
            ],
        ];

        foreach ($workOrders as $row) {
            WorkOrder::query()->firstOrCreate(
                ['work_order_no' => $row['work_order_no']],
                $row,
            );
        }
    }
}
