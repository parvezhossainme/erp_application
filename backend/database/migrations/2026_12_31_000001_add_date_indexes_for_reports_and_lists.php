<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Date columns filtered and sorted by the list screens and reports.
     *
     * @var array<int, array{0: string, 1: string, 2: string}>
     */
    private const INDEXES = [
        ['sales', 'issue_date', 'idx_sales_issue_date'],
        ['purchases', 'purchase_date', 'idx_purchases_purchase_date'],
        ['income_expense_transactions', 'transaction_date', 'idx_income_expense_transactions_transaction_date'],
        ['customer_transactions', 'transaction_date', 'idx_customer_transactions_transaction_date'],
        ['supplier_transactions', 'transaction_date', 'idx_supplier_transactions_transaction_date'],
        ['work_orders', 'issue_date', 'idx_work_orders_issue_date'],
        ['quotations', 'issue_date', 'idx_quotations_issue_date'],
        ['fund_transfers', 'transfer_date', 'idx_fund_transfers_transfer_date'],
        ['cash_withdraws', 'withdraw_date', 'idx_cash_withdraws_withdraw_date'],
        ['inventory_transactions', 'transaction_date', 'idx_inventory_transactions_transaction_date'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $column, $name]) {
            Schema::table($table, function (Blueprint $blueprint) use ($column, $name) {
                $blueprint->index($column, $name);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $column, $name]) {
            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }
};
