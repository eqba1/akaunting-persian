<?php

namespace Modules\Cheques\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

/**
 * L-05
 */
class Cheques implements FromArray, WithHeadings
{
    public function __construct(protected $cheques)
    {
    }

    public function headings(): array
    {
        return array_map(fn ($key) => trans('cheques::general.fields.' . $key), [
            'number', 'sayad_id', 'amount', 'currency_code', 'due_at', 'bank_name', 'branch_code', 'status',
            'description', 'location', 'contact', 'holder', 'owner_name',
        ]);
    }

    public function array(): array
    {
        return $this->cheques->map(fn ($cheque) => [
            $cheque->number,
            $cheque->sayad_id,
            $cheque->amount,
            $cheque->currency_code,
            company_date_input($cheque->due_at),
            $cheque->bank_name,
            $cheque->branch_code,
            trans('cheques::general.statuses.' . $cheque->direction . '.' . $cheque->status),
            $cheque->description,
            $cheque->location->name,
            $cheque->contact->name,
            $cheque->holder->name,
            $cheque->owner_name,
        ])->all();
    }
}
