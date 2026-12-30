<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A quotation line can be described by its description alone; the item
     * name is optional, so allow it to be empty.
     */
    public function up(): void
    {
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->string('item_name')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('quotation_items')->whereNull('item_name')->update(['item_name' => '']);

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->string('item_name')->nullable(false)->change();
        });
    }
};
