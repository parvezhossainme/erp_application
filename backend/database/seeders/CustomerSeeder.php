<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use App\Services\CustomerService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds through CustomerService so the opening balance
     * is posted to the ledger on approval.
     */
    public function run(): void
    {
        $this->call(ChartOfAccountSeeder::class);

        $admin = User::query()->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))->first()
            ?? User::query()->oldest('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        $service = app(CustomerService::class);

        $customers = [
            [
                'name' => 'ABC Corporation',
                'email' => 'info1@abccorp.com',
                'phone' => '+8801700000001',
                'address' => 'Dhaka, Bangladesh',
                'vat_no' => 'VAT123456789',
                'payment_term' => 20,
                'contact_person' => 'Mr. John Doe',
                'contact_person_phone' => '+8801800000001',
                'contact_person_email' => 'john@abccorp.com',
                'country' => 'Bangladesh',
                'opening_date' => Carbon::now()->subMonths(2)->toDateString(),
                'opening_balance' => 0.00,
                'active_status' => true,
                'branch_office_id' => null,
            ],
            [
                'name' => 'XYZ Enterprise',
                'email' => 'contact3@xyze.com',
                'phone' => '+8801900000002',
                'address' => 'Chittagong, Bangladesh',
                'vat_no' => 'VAT987654321',
                'payment_term' => 30,
                'contact_person' => 'Ms. Jane Smith',
                'contact_person_phone' => '+8801600000002',
                'contact_person_email' => 'jane@xyze.com',
                'country' => 'Bangladesh',
                'opening_date' => Carbon::now()->subMonth()->toDateString(),
                'opening_balance' => 1000.00,
                'active_status' => true,
                'branch_office_id' => null,
            ],
        ];

        foreach ($customers as $data) {
            if (Customer::query()->where('email', $data['email'])->exists()) {
                continue;
            }

            $customer = $service->create($data);
            $service->approve($customer);
        }

        Auth::logout();
    }
}
