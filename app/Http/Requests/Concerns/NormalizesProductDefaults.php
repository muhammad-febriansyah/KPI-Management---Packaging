<?php

namespace App\Http\Requests\Concerns;

/**
 * Product prices and status are NOT NULL columns with a default, but the form submits an empty
 * string for a price the user leaves blank and the rules accept it as null. Blank values are
 * replaced by the column default here so they never reach the database as null.
 */
trait NormalizesProductDefaults
{
    protected function prepareForValidation(): void
    {
        $defaults = ['po_price' => 0, 'employee_rate' => 0, 'status' => 'active'];

        $this->merge(array_filter(
            $defaults,
            fn (int|string $default, string $field): bool => $this->has($field) && blank($this->input($field)),
            ARRAY_FILTER_USE_BOTH,
        ));
    }
}
