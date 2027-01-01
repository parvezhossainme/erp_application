<?php

namespace Database\Seeders;

use App\Models\ChartOfAccount;
use App\Models\CompanySetting;
use App\Models\ConcernCompany;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\ApprovalService;
use App\Services\CustomerService;
use App\Services\IncomeExpenseTransactionService;
use App\Services\LedgerPostingService;
use App\Services\ProductService;
use App\Services\PurchaseService;
use App\Services\QuotationService;
use App\Services\SaleService;
use App\Services\SupplierService;
use App\Services\WorkOrderService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Demo data for the Work Order reports: three work orders linked to
 * quotations (each with a "Quotation For" concern company), plus the sales,
 * receipts, purchases and income/expenses that feed the Collection & Due,
 * Sales & Expense and Sales & Expense Details reports.
 *
 * Run with: php artisan db:seed --class=WorkOrderReportDemoSeeder
 */
class WorkOrderReportDemoSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (WorkOrder::query()->where('work_order_no', 'WO-DEMO-001')->exists()) {
            $this->backfillQuotationDetails();
            $this->command?->warn('Work order report demo data already exists, skipping.');

            return;
        }

        $this->call(ChartOfAccountSeeder::class);

        $admin = User::query()->where('email', env('SUPER_ADMIN_EMAIL', 'superadmin@example.com'))->first()
            ?? User::query()->oldest('id')->first();
        if ($admin) {
            Auth::login($admin);
        }

        DB::transaction(function () {
            $companies = $this->seedConcernCompanies();
            $customers = $this->seedCustomers();
            $suppliers = $this->seedSuppliers();
            $products = $this->seedProducts();

            $cash = $this->account('1110');
            $bank = $this->bankAccount();

            $samples = [
                [
                    'customer' => 0,
                    'company' => $companies[0],
                    'work_order_no' => 'WO-DEMO-001',
                    'quotation_no' => 'WO-DEMO-Q-001',
                    'title' => 'Office renovation project',
                    'total' => 120000,
                    'status' => 'In Progress',
                    'sale' => 80000,
                    'paid' => 40000,
                    'payment_account' => $bank,
                    'purchase' => 30000,
                    'supplier' => 0,
                    'expense' => 5000,
                    'income' => 2000,
                ],
                [
                    'customer' => 1,
                    'company' => $companies[1],
                    'work_order_no' => 'WO-DEMO-002',
                    'quotation_no' => 'WO-DEMO-Q-002',
                    'title' => 'Warehouse electrical installation',
                    'total' => 90000,
                    'status' => 'Completed',
                    'sale' => 90000,
                    'paid' => 90000,
                    'payment_account' => $cash,
                    'purchase' => 40000,
                    'supplier' => 1,
                    'expense' => 8000,
                    'income' => 3000,
                ],
                [
                    'customer' => 2,
                    'company' => $companies[0],
                    'work_order_no' => 'WO-DEMO-003',
                    'quotation_no' => 'WO-DEMO-Q-003',
                    'title' => 'Building materials supply',
                    'total' => 60000,
                    'status' => 'Pending',
                    'sale' => 60000,
                    'paid' => 0,
                    'payment_account' => null,
                    'purchase' => 20000,
                    'supplier' => 0,
                    'expense' => 4000,
                    'income' => 0,
                ],
            ];

            $quotationService = app(QuotationService::class);
            $workOrderService = app(WorkOrderService::class);
            $saleService = app(SaleService::class);
            $purchaseService = app(PurchaseService::class);
            $incomeExpenseService = app(IncomeExpenseTransactionService::class);
            $approvalService = app(ApprovalService::class);

            foreach ($samples as $index => $sample) {
                $sequence = $index + 1;
                $issueDate = now()->subDays(8 - $index)->toDateString();

                $quotation = $quotationService->create([
                    'customer_id' => $customers[$sample['customer']]->id,
                    'concern_company_id' => $sample['company']->id,
                    'signature_by' => 'MD. Sohel Rana',
                    'invoice_number' => $sample['quotation_no'],
                    'description' => $sample['title'],
                    'issue_date' => now()->subDays(10 - $index)->toDateString(),
                    'notes' => 'Work order report demo quotation.',
                    'items' => [
                        [
                            'item_name' => $sample['title'].' — main work',
                            'qty' => 1,
                            'unit_price' => round($sample['total'] * 0.6, 2),
                            'discount' => 0,
                            'vat' => 0,
                        ],
                        [
                            'item_name' => $sample['title'].' — finishing work',
                            'qty' => 1,
                            'unit_price' => round($sample['total'] * 0.4, 2),
                            'discount' => 0,
                            'vat' => 0,
                        ],
                    ],
                ]);

                $workOrder = $workOrderService->create([
                    'customer_id' => $customers[$sample['customer']]->id,
                    'quotation_id' => $quotation->id,
                    'concern_company_id' => $sample['company']->id,
                    'work_order_no' => $sample['work_order_no'],
                    'work_title' => $sample['title'],
                    'issue_date' => $issueDate,
                    'total_amount' => (float) $quotation->net_total,
                    'retention_percent' => 5,
                    'deliver_date' => now()->addDays(20 + $index)->toDateString(),
                    'status' => $sample['status'],
                ]);

                if (! $workOrder->isApproved()) {
                    $approvalService->approve($workOrder);
                }

                $product = $products[$index % $products->count()];

                $sale = $saleService->create([
                    'customer_id' => $customers[$sample['customer']]->id,
                    'work_order_id' => $workOrder->id,
                    'invoice_number' => 'WO-DEMO-SINV-00'.$sequence,
                    'description' => $sample['title'].' — sale',
                    'issue_date' => now()->subDays(6 - $index)->toDateString(),
                    'due_date' => now()->addDays(15)->toDateString(),
                    'items' => [[
                        'product_id' => $product->id,
                        'item_name' => $product->name,
                        'qty' => 1,
                        'unit_price' => $sample['sale'],
                        'discount' => 0,
                        'vat' => 0,
                    ]],
                ]);
                $sale = $saleService->approve($sale);

                if ($sample['paid'] > 0) {
                    $saleService->recordPayment($sale, [
                        'payment_account_id' => $sample['payment_account'],
                        'amount' => $sample['paid'],
                        'payment_date' => now()->subDays(4 - $index)->toDateString(),
                        'notes' => 'Work order demo receipt',
                    ]);
                }

                $purchase = $purchaseService->create([
                    'supplier_id' => $suppliers[$sample['supplier']]->id,
                    'work_order_id' => $workOrder->id,
                    'purchase_type' => 'non_asset_item',
                    'invoice_number' => 'WO-DEMO-PINV-00'.$sequence,
                    'description' => $sample['title'].' — purchase',
                    'issue_date' => now()->subDays(5 - $index)->toDateString(),
                    'purchase_date' => now()->subDays(5 - $index)->toDateString(),
                    'items' => [[
                        'product_id' => $product->id,
                        'item_name' => $product->name,
                        'qty' => 1,
                        'unit_price' => $sample['purchase'],
                        'discount' => 0,
                        'vat' => 0,
                    ]],
                ]);
                $purchaseService->approve($purchase);

                $expense = $incomeExpenseService->create([
                    'type' => 'expense',
                    'work_order_id' => $workOrder->id,
                    'income_expense_account_id' => $this->account('5220'),
                    'payment_account_id' => $cash,
                    'amount' => $sample['expense'],
                    'transaction_date' => now()->subDays(3 - $index)->toDateString(),
                    'reference_no' => 'WO-DEMO-EXP-00'.$sequence,
                    'description' => $sample['title'].' — site expense',
                ]);
                $incomeExpenseService->approve($expense);

                if ($sample['income'] > 0) {
                    $income = $incomeExpenseService->create([
                        'type' => 'income',
                        'work_order_id' => $workOrder->id,
                        'income_expense_account_id' => $this->account('4240'),
                        'payment_account_id' => $bank,
                        'amount' => $sample['income'],
                        'transaction_date' => now()->subDays(2 - $index)->toDateString(),
                        'reference_no' => 'WO-DEMO-INC-00'.$sequence,
                        'description' => $sample['title'].' — other income',
                    ]);
                    $incomeExpenseService->approve($income);
                }
            }
        });

        Auth::logout();
    }

    /**
     * @return array<int, ConcernCompany>
     */
    private function seedConcernCompanies(): array
    {
        $mainCompanyId = CompanySetting::query()->oldest('id')->value('id');

        return collect(['Innovative Engineering', 'Green Traders'])
            ->map(function (string $name) use ($mainCompanyId) {
                $company = ConcernCompany::query()->firstOrCreate(
                    ['name' => $name],
                    [
                        'company_setting_id' => $mainCompanyId,
                        'is_active' => true,
                        'signature_by' => ConcernCompanySeeder::DEFAULT_SIGNERS,
                    ],
                );

                if (empty($company->signature_by)) {
                    $company->signature_by = ConcernCompanySeeder::DEFAULT_SIGNERS;
                    $company->save();
                }

                return $company;
            })
            ->all();
    }

    /**
     * Re-running this seeder on an existing demo fills in the "Quotation For"
     * and "Signature By" fields that older versions of the seeder left empty.
     */
    private function backfillQuotationDetails(): void
    {
        $company = ConcernCompanySeeder::defaultCompany();
        $signer = ConcernCompanySeeder::defaultSigner($company);

        Quotation::query()
            ->whereIn('invoice_number', ['WO-DEMO-Q-001', 'WO-DEMO-Q-002', 'WO-DEMO-Q-003'])
            ->get()
            ->each(function (Quotation $quotation) use ($company, $signer) {
                $quotation->fill([
                    'concern_company_id' => $quotation->concern_company_id ?: $company->id,
                    'signature_by' => $quotation->signature_by ?: $signer,
                ]);

                if ($quotation->isDirty()) {
                    $quotation->save();
                }
            });

        WorkOrder::query()
            ->whereIn('work_order_no', ['WO-DEMO-001', 'WO-DEMO-002', 'WO-DEMO-003'])
            ->with('quotation')
            ->get()
            ->each(function (WorkOrder $workOrder) {
                if (! $workOrder->concern_company_id && $workOrder->quotation?->concern_company_id) {
                    $workOrder->concern_company_id = $workOrder->quotation->concern_company_id;
                    $workOrder->save();
                }
            });
    }

    /**
     * @return array<int, Customer>
     */
    private function seedCustomers(): array
    {
        $service = app(CustomerService::class);

        return collect(['WO Demo Builders', 'WO Demo Traders', 'WO Demo Contractors'])
            ->map(function (string $name, int $index) use ($service) {
                $customer = $service->create([
                    'name' => $name,
                    'email' => 'wo.demo.customer'.($index + 1).'@example.com',
                    'phone' => '+88019000000'.($index + 1),
                    'address' => 'Dhaka, Bangladesh',
                    'country' => 'Bangladesh',
                    'payment_term' => 30,
                ]);

                return $service->approve($customer);
            })
            ->all();
    }

    /**
     * @return array<int, Supplier>
     */
    private function seedSuppliers(): array
    {
        $service = app(SupplierService::class);

        return collect(['WO Demo Supplier One', 'WO Demo Supplier Two'])
            ->map(function (string $name, int $index) use ($service) {
                $supplier = $service->create([
                    'name' => $name,
                    'supplier_type' => 'goods',
                    'email' => 'wo.demo.supplier'.($index + 1).'@example.com',
                    'phone' => '+88019000010'.($index + 1),
                    'address' => 'Dhaka, Bangladesh',
                    'payment_term' => 30,
                ]);

                return $service->approve($supplier);
            })
            ->all();
    }

    /**
     * @return Collection<int, Product>
     */
    private function seedProducts(): Collection
    {
        $products = Product::query()->orderBy('id')->limit(3)->get();

        if ($products->count() >= 3) {
            return $products;
        }

        $service = app(ProductService::class);

        foreach (['WO Demo Service Kit', 'WO Demo Electrical Kit', 'WO Demo Material Kit'] as $index => $name) {
            if ($products->count() >= 3) {
                break;
            }

            $products->push($service->create([
                'name' => $name,
                'code' => 'WO-P-00'.($index + 1),
            ]));
        }

        return $products;
    }

    /**
     * A bank account that can receive postings: Bank Accounts (1130) when it
     * is still a leaf, otherwise its first transaction child such as the
     * Demo Bank created by AccountingDemoSeeder.
     */
    private function bankAccount(): int
    {
        $bank = ChartOfAccount::query()
            ->where('account_number', LedgerPostingService::BANK_ACCOUNTS_NUMBER)
            ->firstOrFail();

        if ($bank->canReceiveEntries()) {
            return $bank->id;
        }

        $child = $bank->children()
            ->orderBy('account_number')
            ->orderBy('id')
            ->get()
            ->first(fn (ChartOfAccount $account) => $account->canReceiveEntries());

        if (! $child) {
            throw new \RuntimeException('No transaction bank account is available for the demo data. Seed a child account under Bank Accounts (1130).');
        }

        return $child->id;
    }

    private function account(string $accountNumber): int
    {
        return ChartOfAccount::query()->where('account_number', $accountNumber)->valueOrFail('id');
    }
}
