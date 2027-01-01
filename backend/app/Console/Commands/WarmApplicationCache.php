<?php

namespace App\Console\Commands;

use App\Models\AccountType;
use App\Services\AutomatedAccountService;
use App\Services\ChartOfAccountService;
use App\Services\CompanySettingService;
use App\Services\ConcernCompanyService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class WarmApplicationCache extends Command
{
    protected $signature = 'app:cache-warm
        {--without-optimize : Skip the Laravel optimize step (config, events, routes, views)}';

    protected $description = 'Rebuild the Laravel caches (config, events, routes, views) and warm the reference data caches';

    public function handle(
        CompanySettingService $companySettings,
        ConcernCompanyService $concernCompanies,
        AutomatedAccountService $automatedAccounts,
        ChartOfAccountService $chartOfAccounts,
    ): int {
        Artisan::call('optimize:clear');
        $this->line(trim(Artisan::output()));

        if (! $this->option('without-optimize')) {
            Artisan::call('optimize');
            $this->line(trim(Artisan::output()));
        }

        $companySettings->current();
        AccountType::cached();
        $concernCompanies->all();
        $concernCompanies->all(true);
        $automatedAccounts->settings();
        $chartOfAccounts->options();
        $chartOfAccounts->paymentAccountOptions();

        $this->info('Application caches rebuilt and reference data warmed.');

        return self::SUCCESS;
    }
}
