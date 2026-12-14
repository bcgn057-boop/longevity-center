<?php

namespace App\Rules;

use App\Enums\ProtocolItemType;
use App\Prescriptions\Therapies;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/**
 * A protocol item of type "therapy" must be named after one of the clinic's
 * therapies. Other types are free text. Works for a single item ("name") and
 * for rows in a list ("items.0.name"), by reading the type on the same row.
 */
class TherapyName implements DataAwareRule, ValidationRule
{
    /**
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * @param  array<string, mixed>  $data
     */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $typeKey = preg_replace('/name$/', 'type', $attribute);

        if (Arr::get($this->data, $typeKey) === ProtocolItemType::Therapy->value && ! in_array($value, Therapies::ALL, true)) {
            $fail('Choose one of the listed therapies.');
        }
    }
}
