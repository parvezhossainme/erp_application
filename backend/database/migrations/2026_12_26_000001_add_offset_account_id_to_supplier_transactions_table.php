<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A manually entered supplier "Purchase" transaction debits this account
     * against Accounts Payable in the general ledger.
     */
    public function up(): void
    {
        Schema::table('supplier_transactions', function (Blueprint $table) {
            $table->foreignId('offset_account_id')
                ->nullable()
                ->after('payment_account_id')
                ->constrained('chart_of_accounts')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('supplier_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offset_account_id');
        });
    }
};
