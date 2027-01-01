<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Quotation;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CustomerService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerWorkOrderSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ChartOfAccountSeeder::class);

        $admin = User::query()->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))->first()
            ?? User::query()->oldest('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        // Use the first user as the creator/approver (fallback to null)
        $userId = $admin?->id ?? User::query()->value('id');

        $customerService = app(CustomerService::class);

        // Wipe existing data (safe for dev seeding); delete customers through
        // the service so their opening balance entries are reversed.
        Schema::withoutForeignKeyConstraints(fn () => WorkOrder::query()->forceDelete());
        Customer::query()->get()->each(fn (Customer $customer) => $customerService->delete($customer));

        $customers = [
            [
                'name' => 'Al Noor Trading Co.',
                'email' => 'info@alnoor-trading.com',
                'phone' => '+966501234001',
                'address' => 'King Fahd Road, Riyadh 12211, Saudi Arabia',
                'vat_no' => '300123456700003',
                'payment_term' => 30,
                'contact_person' => 'Ahmed Al-Qahtani',
                'contact_person_phone' => '+966501234011',
                'contact_person_email' => 'ahmed@alnoor-trading.com',
                'country' => 'Saudi Arabia',
                'opening_date' => '2024-01-15',
                'opening_balance' => 25000.00,
                //   'current_balance'         => 25000.00,
                'active_status' => true,
                'branch_office_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
            [
                'name' => 'Saudi Build Solutions LLC',
                'email' => 'accounts44@saudibuild.sa',
                'phone' => '+966501234002',
                'address' => 'Al Olaya District, Riyadh 12611, Saudi Arabia',
                'vat_no' => '300223456700003',
                'payment_term' => 45,
                'contact_person' => 'Faisal Al-Harbi',
                'contact_person_phone' => '+966501234022',
                'contact_person_email' => 'faisal@saudibuild.sa',
                'country' => 'Saudi Arabia',
                'opening_date' => '2024-03-01',
                'opening_balance' => 0.00,
                // 'current_balance'         => 18500.50,
                'active_status' => true,
                'branch_office_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
            [
                'name' => 'Gulf Engineering Works',
                'email' => 'contact@gulfeng.com',
                'phone' => '+971501234003',
                'address' => 'Sheikh Zayed Road, Dubai, UAE',
                'vat_no' => '100123456700003',
                'payment_term' => 20,
                'contact_person' => 'Omar Al-Mansoori',
                'contact_person_phone' => '+971501234033',
                'contact_person_email' => 'omar@gulfeng.com',
                'country' => 'UAE',
                'opening_date' => '2024-05-10',
                'opening_balance' => 12000.00,
                // 'current_balance'         => 12000.00,
                'active_status' => true,
                'branch_office_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
            [
                'name' => 'Al Faisal Contracting Est.',
                'email' => 'billing@alfaisal-contract.com',
                'phone' => '+966501234004',
                'address' => 'Dammam Port Road, Dammam 32241, Saudi Arabia',
                'vat_no' => '300323456700003',
                'payment_term' => 60,
                'contact_person' => 'Khalid Al-Dossari',
                'contact_person_phone' => '+966501234044',
                'contact_person_email' => 'khalid@alfaisal-contract.com',
                'country' => 'Saudi Arabia',
                'opening_date' => '2023-11-20',
                'opening_balance' => 50000.00,
                //  'current_balance'         => 32000.00,
                'active_status' => true,
                'branch_office_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
            [
                'name' => 'Najd Industrial Services',
                'email' => 'finance@najd-industrial.sa',
                'phone' => '+966501234005',
                'address' => 'Industrial City, Jubail 31961, Saudi Arabia',
                'vat_no' => '300423456700003',
                'payment_term' => 30,
                'contact_person' => 'Sultan Al-Otaibi',
                'contact_person_phone' => '+966501234055',
                'contact_person_email' => 'sultan@najd-industrial.sa',
                'country' => 'Saudi Arabia',
                'opening_date' => '2024-07-01',
                'opening_balance' => 0.00,
                // 'current_balance'         => 0.00,
                'active_status' => true,
                'branch_office_id' => null,
                'created_by' => $userId,
                'updated_by' => $userId,
            ],
        ];

        foreach ($customers as $index => $data) {
            unset($data['created_by'], $data['updated_by']);

            $customer = $customerService->create($data);
            $customer = $customerService->approve($customer);

            $this->createWorkOrdersForCustomer($customer, $userId, $index + 1);
        }

        $this->command->info('Seeded '.count($customers).' customers and '.(count($customers) * 2).' work orders.');

        Auth::logout();
    }

    private function createWorkOrdersForCustomer(Customer $customer, ?int $userId, int $seq): void
    {
        $concernCompany = ConcernCompanySeeder::defaultCompany();
        $signatureBy = ConcernCompanySeeder::defaultSigner($concernCompany);

        $workOrders = [
            [
                'work_title' => 'Supply of Structural Steel – Phase 1',
                'work_order_no' => sprintf('WO-%s-001', str_pad((string) $seq, 4, '0', STR_PAD_LEFT)),
                'issue_date' => Carbon::now()->subDays(60)->toDateString(),
                'total_amount' => 125000.00,
                'retention_percent' => 10.00,
                'deliver_date' => Carbon::now()->addDays(30)->toDateString(),
                'status' => 'In Progress',
                'approved_by' => $userId,
                'approved_at' => Carbon::now()->subDays(58),
            ],
            [
                'work_title' => 'Mechanical Installation – Building B',
                'work_order_no' => sprintf('WO-%s-002', str_pad((string) $seq, 4, '0', STR_PAD_LEFT)),
                'issue_date' => Carbon::now()->subDays(15)->toDateString(),
                'total_amount' => 87500.50,
                'retention_percent' => 5.00,
                'deliver_date' => Carbon::now()->addDays(45)->toDateString(),
                'status' => 'Pending',
                'approved_by' => null,
                'approved_at' => null,
            ],
        ];

        foreach ($workOrders as $wo) {
            $quotation = Quotation::withTrashed()->updateOrCreate(
                ['invoice_number' => $wo['work_order_no'].'-Q'],
                [
                    'customer_id' => $customer->id,
                    'concern_company_id' => $concernCompany->id,
                    'signature_by' => $signatureBy,
                    'description' => $wo['work_title'],
                    'issue_date' => $wo['issue_date'],
                    'total_amount' => $wo['total_amount'],
                    'discount_amount' => 0,
                    'vat_amount' => 0,
                    'profit_percent' => 0,
                    'net_total' => $wo['total_amount'],
                    'notes' => 'Sample quotation for work order '.$wo['work_order_no'].'.',
                ],
            );

            if ($quotation->trashed()) {
                $quotation->restore();
            }

            if (! $quotation->items()->exists()) {
                $quotation->items()->create([
                    'item_name' => $wo['work_title'],
                    'description' => $wo['work_title'],
                    'count' => 1,
                    'weight' => 1,
                    'qty' => 1,
                    'unit_price' => $wo['total_amount'],
                    'discount' => 0,
                    'vat' => 0,
                    'total_amount' => $wo['total_amount'],
                ]);
            }

            $customer->workOrders()->create(array_merge($wo, [
                'quotation_id' => $quotation->id,
                'concern_company_id' => $quotation->concern_company_id,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]));
        }
    }
}
