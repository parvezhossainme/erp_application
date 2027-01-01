<?php

namespace App\Http\Requests\Concerns;

use App\Models\AccountType;
use App\Models\ChartOfAccount;
use App\Services\AutomatedAccountService;
use Illuminate\Contracts\Validation\Validator;

/**
 * Shared chart of account checks for requests that record a payment which
 * posts to a cash/bank account and to predefined accounts.
 */
trait ValidatesPaymentAccounts
{
    /**
     * The money must move through an open asset (cash/bank) transaction
     * account, and the automated accounts the double entry posts to must exist.
     *
     * @param  array<int, string>  $requiredAccounts
     */
    protected function validatePaymentAccounts(Validator $validator, string $field, int $paymentAccountId, array $requiredAccounts): void
    {
        $paymentAccount = ChartOfAccount::find($paymentAccountId);

        if ($paymentAccount && $paymentAccount->account_type_id !== AccountType::ASSET) {
            $validator->errors()->add($field, __('The payment account must be an asset (cash/bank) account.'));
        } elseif ($paymentAccount && ! $paymentAccount->canReceiveEntries()) {
            $validator->errors()->add($field, __('This account cannot receive transactions (it is a group, inactive or closed).'));
        }

        $this->validateAutomatedAccounts($validator, $field, $requiredAccounts);
    }

    /**
     * An account of any type (asset, liability, expense, ...) that must be
     * an open transaction account, e.g. either side of an internal transfer.
     *
     * @param  array<int, string>  $requiredAccounts
     */
    protected function validateEntryAccount(Validator $validator, string $field, int $accountId, array $requiredAccounts = []): void
    {
        $account = ChartOfAccount::find($accountId);

        if ($account && ! $account->canReceiveEntries()) {
            $validator->errors()->add($field, __('This account cannot receive transactions (it is a group, inactive or closed).'));
        }

        $this->validateAutomatedAccounts($validator, $field, $requiredAccounts);
    }

    /**
     * @param  array<int, string>  $requiredAccounts
     */
    private function validateAutomatedAccounts(Validator $validator, string $field, array $requiredAccounts): void
    {
        $service = resolve(AutomatedAccountService::class);

        foreach ($requiredAccounts as $key) {
            if (! $service->account($key)) {
                $label = AutomatedAccountService::DEFINITIONS[$key]['label'] ?? $key;
                $validator->errors()->add($field, __('The automated account :account is missing. Set it from Automated Accounts or run the chart of account seeder.', ['account' => $label]));
            }
        }
    }
}
