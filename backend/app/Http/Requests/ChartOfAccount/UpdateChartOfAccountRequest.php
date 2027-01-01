<?php

namespace App\Http\Requests\ChartOfAccount;

use App\Models\ChartOfAccount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateChartOfAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * Authorization is enforced by the `permission:ledger-accounts.update`
     * middleware on the route.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * `account_type_id` is intentionally not editable here — changing the type
     * of an account after entries have posted against it would misclassify
     * their accounting history.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ChartOfAccount $account */
        $account = $this->route('ledger_account');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'account_number' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('chart_of_accounts', 'account_number')->ignore($account->id)],
            'parent_id' => ['sometimes', 'nullable', Rule::exists('chart_of_accounts', 'id')->whereNull('deleted_at')],
            'opening_date' => ['sometimes', 'date'],
            'is_transaction' => ['sometimes', 'boolean'],
            'active_status' => ['sometimes', 'boolean'],
            'is_closed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Keep the hierarchy and posting rules intact when the account moves or
     * changes kind.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var ChartOfAccount $account */
            $account = $this->route('ledger_account');

            if ($account->is_predefined && $this->hasAny(['parent_id', 'is_transaction', 'is_closed'])) {
                $validator->errors()->add('name', __('A predefined account can only be renamed or activated/deactivated.'));

                return;
            }

            $hasChildren = $account->children()->exists();

            if ($account->automated_key !== null) {
                $message = __('This account is used by automatic postings. Change the default account from Automated Accounts before disabling it.');

                if ($this->has('is_transaction') && ! $this->boolean('is_transaction')) {
                    $validator->errors()->add('is_transaction', $message);
                }

                if ($this->has('is_closed') && $this->boolean('is_closed')) {
                    $validator->errors()->add('is_closed', $message);
                }

                if ($this->has('active_status') && ! $this->boolean('active_status')) {
                    $validator->errors()->add('active_status', $message);
                }
            }

            if ($this->has('is_transaction')) {
                $wantsTransaction = $this->boolean('is_transaction');

                if ($wantsTransaction && $hasChildren) {
                    $validator->errors()->add('is_transaction', __('An account with child accounts must be a group account and cannot receive transactions.'));
                } elseif (! $wantsTransaction && $account->is_transaction && $account->hasLedgerActivity()) {
                    $validator->errors()->add('is_transaction', __('An account with a balance or posted entries cannot become a group account. Create a child account to transfer its balance first.'));
                }
            }

            if ($this->filled('parent_id')) {
                $parent = ChartOfAccount::find($this->input('parent_id'));

                if ($parent->id === $account->id || in_array($parent->id, $account->descendantIds(), true)) {
                    $validator->errors()->add('parent_id', __('An account cannot be moved under itself or one of its own children.'));
                } elseif ($parent->is_closed) {
                    $validator->errors()->add('parent_id', __('A closed account cannot have child accounts.'));
                } elseif ($parent->account_type_id !== $account->account_type_id) {
                    $validator->errors()->add('parent_id', __('A child account must have the same type as its parent.'));
                } elseif ((int) $parent->id !== (int) $account->parent_id && $parent->automated_key !== null) {
                    $willBeTransaction = $this->has('is_transaction') ? $this->boolean('is_transaction') : $account->is_transaction;

                    if ($account->automated_key !== null) {
                        $validator->errors()->add('parent_id', __('An automated account cannot be moved under another automated account.'));
                    } elseif (! $willBeTransaction || $hasChildren) {
                        $validator->errors()->add('parent_id', __('A child of an automated account must be a transaction account with no children.'));
                    }
                } elseif ((int) $parent->id !== (int) $account->parent_id && $parent->hasLedgerActivity()) {
                    $willBeTransaction = $this->has('is_transaction') ? $this->boolean('is_transaction') : $account->is_transaction;

                    if (! $willBeTransaction || $hasChildren) {
                        $validator->errors()->add('parent_id', __('This parent holds a balance or ledger history and can only transfer it to a transaction account with no children.'));
                    } elseif ((float) $parent->opening_balance > 0 && (float) $account->opening_balance > 0) {
                        $validator->errors()->add('parent_id', __('Both the parent and this account carry an opening balance; resolve them before moving.'));
                    }
                }
            }
        });
    }
}
