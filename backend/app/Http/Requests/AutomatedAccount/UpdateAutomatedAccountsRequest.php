<?php

namespace App\Http\Requests\AutomatedAccount;

use App\Models\ChartOfAccount;
use App\Rules\Approved;
use App\Rules\PostableAccount;
use App\Services\AutomatedAccountService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAutomatedAccountsRequest extends FormRequest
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
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'accounts' => ['required', 'array'],
            'accounts.*' => ['required', 'integer'],
        ];

        foreach (AutomatedAccountService::DEFINITIONS as $key => $definition) {
            $rules["accounts.{$key}"] = [
                'required',
                'integer',
                Rule::exists('chart_of_accounts', 'id')->whereNull('deleted_at'),
                new Approved(ChartOfAccount::class),
                new PostableAccount($definition['account_type_id']),
            ];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $accounts = $this->input('accounts', []);

            if (! is_array($accounts)) {
                return;
            }

            $unknown = array_diff(array_keys($accounts), array_keys(AutomatedAccountService::DEFINITIONS));

            if ($unknown !== []) {
                $validator->errors()->add('accounts', __('Unknown automated account key: :key.', ['key' => implode(', ', $unknown)]));
            }

            $ids = array_map('intval', array_values($accounts));

            if (count($ids) !== count(array_unique($ids))) {
                $validator->errors()->add('accounts', __('Each automated account must be a different account.'));
            }
        });
    }
}
