<?php

namespace App\Http\Requests\CashWithdraw;

use App\Http\Requests\Concerns\ValidatesPaymentAccounts;
use App\Models\ChartOfAccount;
use App\Rules\Approved;
use App\Rules\MonetaryAmount;
use App\Services\AutomatedAccountService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCashWithdrawRequest extends FormRequest
{
    use ValidatesPaymentAccounts;

    /**
     * Determine if the user is authorized to make this request.
     *
     * Authorization is enforced by the `permission:cash-withdraws.create`
     * middleware on the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'withdraw_by_emp_id' => ['required', 'integer', Rule::exists('employee_info', 'id')->withoutTrashed()],
            'credit_account_id' => ['required', 'different:debit_account_id', Rule::exists('chart_of_accounts', 'id')->whereNull('deleted_at'), new Approved(ChartOfAccount::class)],
            'debit_account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->whereNull('deleted_at'), new Approved(ChartOfAccount::class)],
            'withdraw_date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01', new MonetaryAmount],
            'purpose' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * Both accounts must be open asset (cash/bank) transaction accounts.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['credit_account_id', 'debit_account_id'])) {
                return;
            }

            $pettyCashId = resolve(AutomatedAccountService::class)->accountId(AutomatedAccountService::PETTY_CASH);

            if (! $pettyCashId) {
                $validator->errors()->add('debit_account_id', __('The automated Petty Cash account is missing. Set it from Automated Accounts.'));

                return;
            }

            if ((int) $this->input('debit_account_id') !== $pettyCashId) {
                $validator->errors()->add('debit_account_id', __('The debit account must be the configured Petty Cash account.'));

                return;
            }

            $this->validatePaymentAccounts($validator, 'credit_account_id', (int) $this->input('credit_account_id'), []);
            $this->validatePaymentAccounts($validator, 'debit_account_id', (int) $this->input('debit_account_id'), []);
        });
    }
}
