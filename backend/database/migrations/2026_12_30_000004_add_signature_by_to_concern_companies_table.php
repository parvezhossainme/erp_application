<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The people who can sign a quotation issued for a concern company.
     *
     * @var array<int, string>
     */
    private const DEFAULT_SIGNERS = ['MD. Ehsanul Haque Dewan', 'MD. Sohel Rana'];

    /**
     * Each concern company keeps its own list of signers for quotations.
     */
    public function up(): void
    {
        Schema::table('concern_companies', function (Blueprint $table) {
            $table->json('signature_by')->nullable()->after('address');
        });

        DB::table('concern_companies')
            ->whereNull('signature_by')
            ->update(['signature_by' => json_encode(self::DEFAULT_SIGNERS)]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('concern_companies', function (Blueprint $table) {
            $table->dropColumn('signature_by');
        });
    }
};
