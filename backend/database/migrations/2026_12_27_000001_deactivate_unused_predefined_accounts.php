<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The new predefined accounts that had no equivalent in the previous
     * chart; they start inactive until needed.
     *
     * @var array<int, string>
     */
    private const INACTIVE_ACCOUNTS = [
        '1140', '1160', '1180', '1192', '1193', '1195', '1196', '1197',
        '1210', '1220', '1230', '1250', '1260', '1270', '1280', '1290', '1291', '1292', '1293', '1294',
        '2130', '2140', '2150', '2160', '2180', '2191', '2192', '2193', '2194', '2195',
        '2220', '2230', '2240', '2250', '2260',
        '3120', '3130', '3140', '3220', '3240',
        '4130', '4140', '4150', '4160', '4210', '4220', '4230',
        '5110', '5130', '5140', '5150', '5160',
        '5270', '5280', '5290', '5291', '5292', '5293', '5294', '5295', '5296',
        '5320', '5330', '5340', '5410', '5420', '5430',
    ];

    /**
     * Run the migrations.
     *
     * Deactivates the predefined ledger accounts that were not part of the
     * previous chart, keeping the groups, subgroups, old-equivalent accounts,
     * Bank Charges (5310) and any custom accounts untouched. Also removes the
     * duplicate predefined Petty Cash account (1120) when unused and renames
     * Cash in Hand (1110) to Petty Cash, the account every cash withdrawal
     * goes into.
     */
    public function up(): void
    {
        DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->whereIn('account_number', self::INACTIVE_ACCOUNTS)
            ->update([
                'active_status' => false,
                'updated_at' => now(),
            ]);

        $this->removeDuplicatePettyCashAccount();

        DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->where('account_number', '1110')
            ->where('name', 'Cash in Hand')
            ->update([
                'name' => 'Petty Cash',
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->whereIn('account_number', self::INACTIVE_ACCOUNTS)
            ->update([
                'active_status' => true,
                'updated_at' => now(),
            ]);

        DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->where('account_number', '1110')
            ->where('name', 'Petty Cash')
            ->update([
                'name' => 'Cash in Hand',
                'updated_at' => now(),
            ]);

        DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->where('account_number', '1120')
            ->whereNotNull('deleted_at')
            ->update([
                'deleted_at' => null,
                'updated_at' => now(),
            ]);
    }

    /**
     * Soft-delete the predefined 1120 account when it has no children and no
     * journal lines, so foreign keys stay valid and the row leaves the chart.
     */
    private function removeDuplicatePettyCashAccount(): void
    {
        $account = DB::table('chart_of_accounts')
            ->where('is_predefined', true)
            ->where('account_number', '1120')
            ->whereNull('deleted_at')
            ->first();

        if (! $account) {
            return;
        }

        $hasChildren = DB::table('chart_of_accounts')
            ->where('parent_id', $account->id)
            ->exists();

        $hasJournalLines = DB::table('account_transaction_details')
            ->where('chart_of_account_id', $account->id)
            ->exists();

        if ($hasChildren || $hasJournalLines) {
            return;
        }

        DB::table('chart_of_accounts')
            ->where('id', $account->id)
            ->update([
                'deleted_at' => now(),
                'updated_at' => now(),
            ]);
    }
};
