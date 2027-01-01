<?php

namespace App\Http\Requests\ChartOfAccount;

use App\Models\ChartOfAccount;
use App\Rules\MonetaryAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreChartOfAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Authorization is enforced by the `permission:ledger-accounts.create`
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
            'name' => ['required', 'string', 'max:255'],
            'account_number' => ['nullable', 'string', 'max:50', Rule::unique('chart_of_accounts', 'account_number')],
            // Omitted for a child account, which inherits its parent's type.
            'account_type_id' => ['required_without:parent_id', 'nullable', Rule::exists('account_types', 'id')],
            'parent_id' => ['nullable', Rule::exists('chart_of_accounts', 'id')->whereNull('deleted_at')],
            'opening_date' => ['nullable', 'date'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', new MonetaryAmount],
            'is_transaction' => ['nullable', 'boolean'],
            'active_status' => ['nullable', 'boolean'],
        ];
    }

    /**
     * A child account must hang under an open account of its own type, and an
     * opening balance can only belong to a transaction account and be payable
     * to the paisa.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $validator->errors()->hasAny(['parent_id', 'account_type_id']) && $this->filled('parent_id')) {
                $parent = ChartOfAccount::find($this->input('parent_id'));

                if ($parent->is_closed) {
                    $validator->errors()->add('parent_id', __('A closed account cannot have child accounts.'));
                }

                if ($this->filled('account_type_id') && (int) $this->input('account_type_id') !== $parent->account_type_id) {
                    $validator->errors()->add('account_type_id', __('A child account must have the same type as its parent.'));
                }

                if ($parent->automated_key !== null && ! $this->boolean('is_transaction')) {
                    $validator->errors()->add('is_transaction', __('A child of an automated account must be a transaction account.'));
                }

                // The parent becomes a group header; its balance and ledger
                // history move to the new child, which must be able to hold them.
                if ($parent->hasLedgerActivity()) {
                    if (! $this->boolean('is_transaction')) {
                        $validator->errors()->add('is_transaction', __('This parent holds a balance or ledger history, so the new child must be a transaction account to receive it.'));
                    }

                    if ((float) $this->input('opening_balance', 0) > 0) {
                        $validator->errors()->add('opening_balance', __('The new child inherits the parent\'s balance; leave the opening balance at 0.'));
                    }
                }
            }

            if ($validator->errors()->has('opening_balance')) {
                return;
            }

            $openingBalance = (float) $this->input('opening_balance', 0);

            if ($openingBalance > 0 && ! $this->boolean('is_transaction')) {
                $validator->errors()->add('opening_balance', __('Only a transaction account can have an opening balance.'));
            }

        });
    }
}
