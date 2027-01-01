<?php

use App\Models\ChartOfAccount;
use App\Services\LedgerPostingService;
use Database\Seeders\ChartOfAccountSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(ChartOfAccountSeeder::class);
    $this->cash = ChartOfAccount::query()->where('account_number', '1110')->first();
    $this->bank = ChartOfAccount::query()->where('account_number', '1130')->first();
});

it('passes a journal written through the posting service', function () {
    app(LedgerPostingService::class)->post(null, ['date' => '2026-03-01'], [
        ['account_id' => $this->bank->id, 'debit' => 10],
        ['account_id' => $this->cash->id, 'credit' => 10],
    ]);

    expect(Artisan::call('ledger:audit'))->toBe(0);
});

it('finds an unbalanced entry and a posting with both sides on one line', function () {
    $header = DB::table('account_transactions')->insertGetId([
        'date' => '2026-03-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('account_transaction_details')->insert([
        ['account_transaction_id' => $header, 'chart_of_account_id' => $this->bank->id, 'debit' => 10, 'credit' => 10],
        ['account_transaction_id' => $header, 'chart_of_account_id' => $this->cash->id, 'debit' => 0, 'credit' => 5],
    ]);

    expect(Artisan::call('ledger:audit', ['--json' => true]))->toBe(1);

    $report = json_decode(Artisan::output(), true);
    expect($report['unbalanced_entries'])->toHaveCount(1)
        ->and($report['invalid_lines'])->toHaveCount(1);
});

it('reports an automated account that cannot receive entries', function () {
    ChartOfAccount::query()->where('account_number', '1110')->update(['automated_key' => null]);
    ChartOfAccount::factory()->asset()->group()->create(['automated_key' => 'petty_cash']);

    expect(Artisan::call('ledger:audit', ['--json' => true]))->toBe(1);

    $report = json_decode(Artisan::output(), true);

    expect(collect($report['invalid_automated_accounts'])->pluck('key'))->toContain('petty_cash');
});
