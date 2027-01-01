<?php

namespace Database\Seeders;

use App\Models\ConcernCompany;
use App\Models\Customer;
use App\Models\Quotation;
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

        $concernCompany = ConcernCompanySeeder::defaultCompany();
        $signatureBy = ConcernCompanySeeder::defaultSigner($concernCompany);

        $workOrders = [
            [
                'quotation_number' => 'WO-Q-2026-001',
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
                'quotation_number' => 'WO-Q-2026-002',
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
            $quotationNumber = $row['quotation_number'];
            unset($row['quotation_number']);

            $quotation = Quotation::query()->firstOrCreate(
                ['invoice_number' => $quotationNumber],
                [
                    'customer_id' => $row['customer_id'],
                    'concern_company_id' => $concernCompany->id,
                    'signature_by' => $signatureBy,
                    'description' => $row['work_title'],
                    'issue_date' => $row['issue_date'],
                    'total_amount' => $row['total_amount'],
                    'discount_amount' => 0,
                    'vat_amount' => 0,
                    'profit_percent' => 0,
                    'net_total' => $row['total_amount'],
                    'notes' => 'Sample quotation for work order '.$row['work_order_no'].'.',
                ],
            );

            $quotation->fill([
                'concern_company_id' => $quotation->concern_company_id ?: $concernCompany->id,
                'signature_by' => $quotation->signature_by ?: $signatureBy,
            ]);

            if ($quotation->isDirty()) {
                $quotation->save();
            }

            if (! $quotation->items()->exists()) {
                $quotation->items()->create([
                    'item_name' => $row['work_title'],
                    'description' => $row['work_title'],
                    'count' => 1,
                    'weight' => 1,
                    'qty' => 1,
                    'unit_price' => $row['total_amount'],
                    'discount' => 0,
                    'vat' => 0,
                    'total_amount' => $row['total_amount'],
                ]);
            }

            $workOrder = WorkOrder::query()->firstOrCreate(
                ['work_order_no' => $row['work_order_no']],
                [
                    ...$row,
                    'quotation_id' => $quotation->id,
                    'concern_company_id' => $quotation->concern_company_id,
                ],
            );

            $workOrder->fill([
                'quotation_id' => $workOrder->quotation_id ?: $quotation->id,
                'concern_company_id' => $workOrder->concern_company_id ?: $quotation->concern_company_id,
            ]);

            if ($workOrder->isDirty()) {
                $workOrder->save();
            }
        }

        $this->backfillMissingQuotations($concernCompany, $signatureBy);
    }

    /**
     * Give every work order that has no linked quotation (or no "Quotation
     * For" company) a quotation with the default concern company and signer,
     * so older seeded work orders show their "Quotation For" like new ones.
     */
    private function backfillMissingQuotations(ConcernCompany $concernCompany, string $signatureBy): void
    {
        $workOrders = WorkOrder::query()
            ->where(function ($query) {
                $query->whereNull('quotation_id')->orWhereNull('concern_company_id');
            })
            ->get();

        foreach ($workOrders as $workOrder) {
            $quotation = $workOrder->quotation_id
                ? Quotation::withTrashed()->find($workOrder->quotation_id)
                : null;

            if (! $quotation) {
                $quotation = Quotation::withTrashed()->firstOrCreate(
                    ['invoice_number' => $workOrder->work_order_no.'-Q'],
                    [
                        'customer_id' => $workOrder->customer_id,
                        'concern_company_id' => $concernCompany->id,
                        'signature_by' => $signatureBy,
                        'description' => $workOrder->work_title,
                        'issue_date' => $workOrder->issue_date?->toDateString() ?? today()->toDateString(),
                        'total_amount' => $workOrder->total_amount,
                        'discount_amount' => 0,
                        'vat_amount' => 0,
                        'profit_percent' => 0,
                        'net_total' => $workOrder->total_amount,
                        'notes' => 'Sample quotation for work order '.$workOrder->work_order_no.'.',
                    ],
                );
            }

            if ($quotation->trashed()) {
                $quotation->restore();
            }

            $quotation->fill([
                'concern_company_id' => $quotation->concern_company_id ?: $concernCompany->id,
                'signature_by' => $quotation->signature_by ?: $signatureBy,
            ]);

            if ($quotation->isDirty()) {
                $quotation->save();
            }

            if (! $quotation->items()->exists()) {
                $quotation->items()->create([
                    'item_name' => $workOrder->work_title,
                    'description' => $workOrder->work_title,
                    'count' => 1,
                    'weight' => 1,
                    'qty' => 1,
                    'unit_price' => $workOrder->total_amount,
                    'discount' => 0,
                    'vat' => 0,
                    'total_amount' => $workOrder->total_amount,
                ]);
            }

            $workOrder->fill([
                'quotation_id' => $workOrder->quotation_id ?: $quotation->id,
                'concern_company_id' => $workOrder->concern_company_id ?: $quotation->concern_company_id,
            ]);

            if ($workOrder->isDirty()) {
                $workOrder->save();
            }
        }
    }
}
