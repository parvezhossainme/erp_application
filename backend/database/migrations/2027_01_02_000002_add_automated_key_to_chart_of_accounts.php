<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Default account numbers for each automated posting purpose. Kept here
     * instead of referencing the service so this migration stays stable.
     *
     * @var array<string, string>
     */
    private array $defaults = [
        'petty_cash' => '1110',
        'accounts_receivable' => '1150',
        'inventory' => '1170',
        'employee_advances' => '1191',
        'accounts_payable' => '2110',
        'salary_payable' => '2120',
        'owner_capital' => '3110',
        'sales_revenue' => '4110',
        'purchases' => '5120',
        'salary_expense' => '5210',
        'bank_charges' => '5310',
    ];

    /**
     * Run the migrations.
     *
     * Marks the account used for each automatic debit/credit posting. A
     * unique key lets the Automated Accounts modal move a purpose to another
     * leaf account without a separate table.
     */
    public function up(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->string('automated_key', 64)->nullable()->unique()->after('is_predefined');
        });

        foreach ($this->defaults as $key => $accountNumber) {
            DB::table('chart_of_accounts')
                ->where('account_number', $accountNumber)
                ->whereNull('deleted_at')
                ->update(['automated_key' => $key]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropUnique(['automated_key']);
        });

        Schema::table('chart_of_accounts', function (Blueprint $table) {
            $table->dropColumn('automated_key');
        });
    }
};
