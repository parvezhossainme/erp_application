<?php

namespace App\Rules;

use App\Models\ChartOfAccount;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * The selected account must be an open, active leaf transaction account.
 * Pair this with an `exists` rule so a missing id is reported by that rule.
 */
class PostableAccount implements ValidationRule
{
    public function __construct(private readonly ?int $accountTypeId = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $account = ChartOfAccount::query()->find($value);

        if (! $account) {
            return;
        }

        if ($this->accountTypeId !== null && $account->account_type_id !== $this->accountTypeId) {
            $fail(__('The selected :attribute must be an account of the required type.'));

            return;
        }

        if (! $account->canReceiveEntries()) {
            $fail(__('The selected :attribute cannot receive transactions (it is a group, inactive or closed).'));
        }
    }
}
