<?php

namespace Modules\Cheques\Http\Requests;

use Illuminate\Support\Arr;
use Modules\Cheques\Support\Dates;

/**
 * Converts the request's $jalali_dates fields to Gregorian before validation.
 */
trait ConvertsJalaliDates
{
    protected function prepareForValidation()
    {
        parent::prepareForValidation();

        $keys = collect($this->jalali_dates)->map(fn ($field) => strtok($field, '.'))->unique()->all();

        $input = Arr::only($this->all(), $keys);

        $this->merge(Dates::convert($input, $this->jalali_dates));
    }
}
