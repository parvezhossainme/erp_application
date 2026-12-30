<?php

namespace Database\Seeders;

use App\Models\CashWithdraw;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CashWithdrawService;
use App\Services\ChartOfAccountService;
use App\Services\CustomerService;
use App\Services\EmployeeService;
use App\Services\FundTransferService;
use App\Services\IncomeExpenseTransactionService;
use App\Services\ProductService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use App\Services\SupplierPaymentService;
use App\Services\SupplierService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo records for every accounting module: products, customers and suppliers
 * (with opening balances), sales and receipts, purchases and supplier
 * payments, income and expenses, a fund transfer with bank charge and a cash
 * withdrawal into petty cash. Everything goes through the application
 * services, so the ledgers and balances stay consistent.
 *
 * Run with: php artisan db:seed --class=AccountingDemoSeeder
 */
class AccountingDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (Customer::query()->where('email', 'acc.demo.customer1@example.com')->exists()) {
            $this->command?->warn('Accounting demo data already exists, skipping.');

            return;
        }

        $this->call(ChartOfAccountSeeder::class);

        $admin = User::query()->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))->first()
            ?? User::query()->oldest('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        DB::transaction(function () {
            $cash = $this->account('1110');
            $bank = $this->account('1130');
            $demoBank = $this->demoBankAccount($bank);

            $products = $this->seedProducts();
            $customers = $this->seedCustomers();
            $suppliers = $this->seedSuppliers();

            $this->seedSales($customers, $products, $cash, $demoBank);
            $this->seedPurchases($suppliers, $products, $cash, $demoBank);
            $this->seedIncomeAndExpenses($cash, $demoBank);
            $this->seedFundTransfer($cash, $demoBank);
            $this->seedCashWithdraw($demoBank, $cash);
        });

        Auth::logout();
    }

    /**
     * A sub-bank account under Bank Accounts, so the dashboard shows the
     * parent/child bank hierarchy with activity.
     */
    private function demoBankAccount(int $bankId): int
    {
        $existing = ChartOfAccount::query()->where('name', 'Demo Bank')->first();

        if ($existing) {
            return $existing->id;
        }

        $service = app(ChartOfAccountService::class);
        $bank = ChartOfAccount::findOrFail($bankId);

        $account = $service->create([
            'name' => 'Demo Bank',
            'account_number' => $service->nextChildAccountNumber($bank),
            'parent_id' => $bank->id,
            'is_transaction' => true,
            'active_status' => true,
        ]);

        return $service->approve($account)->id;
    }

    /**
     * @return array<int, Product>
     */
    private function seedProducts(): array
    {
        $products = [
            ['Demo Laptop', 'ACC-P-001'],
            ['Demo Office Chair', 'ACC-P-002'],
            ['Demo Printer', 'ACC-P-003'],
            ['Demo Stationery Pack', 'ACC-P-004'],
            ['Demo Networking Kit', 'ACC-P-005'],
        ];

        return collect($products)->map(fn (array $product) => app(ProductService::class)->create([
            'name' => $product[0],
            'code' => $product[1],
        ]))->all();
    }

    /**
     * @return array<int, Customer>
     */
    private function seedCustomers(): array
    {
        $rows = [
            ['Acc Demo Builders', 15000],
            ['Acc Demo Traders', 0],
            ['Acc Demo Contractors', 8000],
        ];

        $service = app(CustomerService::class);

        return collect($rows)->map(function (array $row, int $index) use ($service) {
            [$name, $openingBalance] = $row;

            $customer = $service->create([
                'name' => $name,
                'email' => 'acc.demo.customer'.($index + 1).'@example.com',
                'phone' => '+88017000000'.($index + 1),
                'address' => 'Dhaka, Bangladesh',
                'country' => 'Bangladesh',
                'payment_term' => 30,
                'opening_date' => now()->subDays(30)->toDateString(),
                'opening_balance' => $openingBalance,
            ]);

            return $service->approve($customer);
        })->all();
    }

    /**
     * @return array<int, Supplier>
     */
    private function seedSuppliers(): array
    {
        $rows = [
            ['Acc Demo Supplier One', 10000],
            ['Acc Demo Supplier Two', 5000],
            ['Acc Demo Supplier Three', 0],
        ];

        $service = app(SupplierService::class);

        return collect($rows)->map(function (array $row, int $index) use ($service) {
            [$name, $openingBalance] = $row;

            $supplier = $service->create([
                'name' => $name,
                'supplier_type' => 'goods',
                'email' => 'acc.demo.supplier'.($index + 1).'@example.com',
                'phone' => '+88018000000'.($index + 1),
                'address' => 'Dhaka, Bangladesh',
                'payment_term' => 30,
                'opening_balance' => $openingBalance,
            ]);

            return $service->approve($supplier);
        })->all();
    }

    /**
     * @param  array<int, Customer>  $customers
     * @param  array<int, Product>  $products
     */
    private function seedSales(array $customers, array $products, int $cashAccountId, int $demoBankId): void
    {
        $service = app(SaleService::class);

        $rows = [
            [
                'customer' => 0,
                'invoice' => 'ACC-DEMO-SINV-001',
                'days_ago' => 20,
                'items' => [[0, 1, 85000], [1, 2, 12000]],
                'paid' => 50000,
                'account' => $demoBankId,
            ],
            [
                'customer' => 1,
                'invoice' => 'ACC-DEMO-SINV-002',
                'days_ago' => 14,
                'items' => [[2, 1, 25000], [3, 10, 1500]],
                'paid' => 40000,
                'account' => $cashAccountId,
            ],
            [
                'customer' => 2,
                'invoice' => 'ACC-DEMO-SINV-003',
                'days_ago' => 7,
                'items' => [[4, 2, 18000]],
                'paid' => 0,
                'account' => null,
            ],
        ];

        foreach ($rows as $row) {
            $sale = $service->create([
                'customer_id' => $customers[$row['customer']]->id,
                'invoice_number' => $row['invoice'],
                'description' => 'Accounting demo sale',
                'issue_date' => now()->subDays($row['days_ago'])->toDateString(),
                'due_date' => now()->subDays($row['days_ago'])->addDays(30)->toDateString(),
                'items' => collect($row['items'])->map(fn (array $item) => [
                    'product_id' => $products[$item[0]]->id,
                    'item_name' => $products[$item[0]]->name,
                    'qty' => $item[1],
                    'unit_price' => $item[2],
                    'discount' => 0,
                    'vat' => 0,
                ])->all(),
            ]);

            $sale = $service->approve($sale);

            if ($row['paid'] > 0) {
                $service->recordPayment($sale, [
                    'payment_account_id' => $row['account'],
                    'amount' => $row['paid'],
                    'payment_date' => now()->subDays($row['days_ago'] - 3)->toDateString(),
                    'notes' => 'Accounting demo receipt',
                ]);
            }
        }
    }

    /**
     * @param  array<int, Supplier>  $suppliers
     * @param  array<int, Product>  $products
     */
    private function seedPurchases(array $suppliers, array $products, int $cashAccountId, int $demoBankId): void
    {
        $purchaseService = app(PurchaseService::class);
        $paymentService = app(SupplierPaymentService::class);

        $rows = [
            [
                'supplier' => 0,
                'invoice' => 'ACC-DEMO-PINV-001',
                'type' => 'asset_item',
                'days_ago' => 24,
                'items' => [[0, 1, 60000], [1, 2, 10000]],
                'paid' => 50000,
                'account' => $demoBankId,
            ],
            [
                'supplier' => 1,
                'invoice' => 'ACC-DEMO-PINV-002',
                'type' => 'non_asset_item',
                'days_ago' => 18,
                'items' => [[3, 50, 1000]],
                'paid' => 50000,
                'account' => $cashAccountId,
            ],
        ];

        foreach ($rows as $row) {
            $purchase = $purchaseService->create([
                'supplier_id' => $suppliers[$row['supplier']]->id,
                'purchase_type' => $row['type'],
                'invoice_number' => $row['invoice'],
                'description' => 'Accounting demo purchase',
                'issue_date' => now()->subDays($row['days_ago'])->toDateString(),
                'purchase_date' => now()->subDays($row['days_ago'])->toDateString(),
                'items' => collect($row['items'])->map(fn (array $item) => [
                    'product_id' => $products[$item[0]]->id,
                    'item_name' => $products[$item[0]]->name,
                    'qty' => $item[1],
                    'unit_price' => $item[2],
                    'discount' => 0,
                    'vat' => 0,
                ])->all(),
            ]);

            $purchase = $purchaseService->approve($purchase);

            if ($row['paid'] > 0) {
                $payment = $paymentService->create([
                    'supplier_id' => $purchase->supplier_id,
                    'purchase_id' => $purchase->id,
                    'payment_account_id' => $row['account'],
                    'payment_date' => now()->subDays($row['days_ago'] - 4)->toDateString(),
                    'bill_amount' => $row['paid'],
                    'bank_charge' => 0,
                    'remarks' => 'Accounting demo supplier payment',
                ]);
                $paymentService->approve($payment);
            }
        }
    }

    private function seedIncomeAndExpenses(int $cashAccountId, int $demoBankId): void
    {
        $service = app(IncomeExpenseTransactionService::class);

        $rows = [
            ['income', '4120', $demoBankId, 25000, 'ACC-DEMO-INC-001', 'Service income'],
            ['income', '4240', $cashAccountId, 5000, 'ACC-DEMO-INC-002', 'Other income'],
            ['income', '4240', $cashAccountId, 50000, 'ACC-DEMO-INC-003', 'Owner cash injection'],
            ['expense', '5220', $cashAccountId, 15000, 'ACC-DEMO-EXP-001', 'Office rent'],
            ['expense', '5230', $demoBankId, 3500, 'ACC-DEMO-EXP-002', 'Electricity bill'],
            ['expense', '5240', $cashAccountId, 2200, 'ACC-DEMO-EXP-003', 'Office stationery'],
            ['expense', '5260', $cashAccountId, 1800, 'ACC-DEMO-EXP-004', 'Delivery transport'],
        ];

        foreach ($rows as $index => [$type, $accountNumber, $paymentAccountId, $amount, $reference, $description]) {
            $transaction = $service->create([
                'type' => $type,
                'income_expense_account_id' => $this->account($accountNumber),
                'payment_account_id' => $paymentAccountId,
                'amount' => $amount,
                'transaction_date' => now()->subDays(12 - $index)->toDateString(),
                'reference_no' => $reference,
                'description' => $description,
            ]);
            $service->approve($transaction);
        }
    }

    private function seedFundTransfer(int $cashAccountId, int $demoBankId): void
    {
        $service = app(FundTransferService::class);

        $transfer = $service->create([
            'credit_account_id' => $cashAccountId,
            'debit_account_id' => $demoBankId,
            'receipt_no' => 'ACC-DEMO-FT-001',
            'transfer_date' => now()->subDays(5)->toDateString(),
            'amount' => 5000,
            'bank_charge' => 50,
            'vat' => 7.5,
            'remarks' => 'Accounting demo cash deposit to bank',
        ]);
        $service->approve($transfer);
    }

    private function seedCashWithdraw(int $demoBankId, int $cashAccountId): void
    {
        $employee = Employee::query()->where('email', 'acc.demo.employee@example.com')->first();

        if (! $employee) {
            $employee = app(EmployeeService::class)->create([
                'employee_code' => 'EMP-ACC-001',
                'name' => 'Demo Accountant',
                'gender' => 'Male',
                'phone' => '01700000000',
                'email' => 'acc.demo.employee@example.com',
                'joining_date' => now()->subYear()->toDateString(),
                'department_id' => Department::firstOrCreate(['name' => 'Accounts'])->id,
                'designation_id' => Designation::firstOrCreate(['name' => 'Accountant'])->id,
                'employment_type' => 'Permanent',
                'status' => 'Active',
                'detail' => [],
            ]);
        }

        if (CashWithdraw::query()->where('purpose', 'ACC-DEMO-CW-001')->exists()) {
            return;
        }

        $service = app(CashWithdrawService::class);

        $withdraw = $service->create([
            'credit_account_id' => $demoBankId,
            'debit_account_id' => $cashAccountId,
            'withdraw_by_emp_id' => $employee->id,
            'withdraw_date' => now()->subDays(2)->toDateString(),
            'amount' => 2500,
            'purpose' => 'ACC-DEMO-CW-001',
        ]);
        $service->approve($withdraw);
    }

    private function account(string $accountNumber): int
    {
        return ChartOfAccount::query()->where('account_number', $accountNumber)->valueOrFail('id');
    }
}
