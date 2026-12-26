<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A money value that fits the ledger's decimal(15,2) columns without losing
 * precision: at most 9999999999999.99 and no fractions smaller than one paisa.
 */
class MonetaryAmount implements ValidationRule
{
    public const MAX = 9999999999999.99;

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value)) {
            return;
        }

        $amount = (float) $value;

        if (abs($amount) > self::MAX) {
            $fail(__('The :attribute cannot exceed :max.', [
                'attribute' => $attribute,
                'max' => number_format(self::MAX, 2, '.', ''),
            ]));
        }

        if (abs(round($amount, 2) - $amount) > 0.0000001) {
            $fail(__('The :attribute cannot have more than two decimal places.'));
        }
    }
}
