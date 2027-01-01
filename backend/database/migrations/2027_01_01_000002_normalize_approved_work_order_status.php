<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Legacy seeded work orders used "Approved" as a status, which is not one
     * of WorkOrder::STATUSES (approval is tracked by approved_at/approved_by).
     * Normalise them to a valid status so status filters and the edit form
     * accept them.
     */
    public function up(): void
    {
        DB::table('work_orders')
            ->where('status', 'Approved')
            ->update(['status' => 'In Progress']);
    }

    /**
     * The original "Approved" rows cannot be distinguished from ones that were
     * genuinely In Progress, so this data fix is not reversed.
     */
    public function down(): void
    {
        //
    }
};
