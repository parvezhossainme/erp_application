<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Composite indexes for the list/report filters that combine a party or
     * document with a date/status.
     *
     * @var array<int, array{0: string, 1: array<int, string>, 2: string}>
     */
    private const INDEXES = [
        ['customer_transactions', ['customer_id', 'status', 'transaction_date'], 'idx_customer_transactions_customer_status_date'],
        ['customer_transactions', ['work_order_id', 'transaction_type', 'status'], 'idx_customer_transactions_work_order_type_status'],
        ['supplier_transactions', ['supplier_id', 'status', 'transaction_date'], 'idx_supplier_transactions_supplier_status_date'],
        ['sales', ['customer_id', 'issue_date'], 'idx_sales_customer_issue_date'],
        ['purchases', ['supplier_id', 'purchase_date'], 'idx_purchases_supplier_purchase_date'],
        ['work_orders', ['customer_id', 'issue_date'], 'idx_work_orders_customer_issue_date'],
        ['quotations', ['customer_id', 'issue_date'], 'idx_quotations_customer_issue_date'],
        ['income_expense_transactions', ['type', 'transaction_date'], 'idx_income_expense_transactions_type_date'],
        ['account_transaction_details', ['chart_of_account_id', 'account_transaction_id'], 'idx_account_transaction_details_account_transaction'],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as [$table, $columns, $name]) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                $blueprint->index($columns, $name);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as [$table, $columns, $name]) {
            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }
};
