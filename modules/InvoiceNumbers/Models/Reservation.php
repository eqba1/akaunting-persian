<?php

namespace Modules\InvoiceNumbers\Models;

use App\Traits\Tenants;
use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * An invoice number that has been used in a company. Rows are never deleted, so a number is never
 * handed out or accepted twice — not even after the invoice is deleted.
 */
class Reservation extends Eloquent
{
    use Tenants;

    protected $table = 'invoice_number_reservations';

    protected $fillable = ['company_id', 'type', 'number', 'document_id'];
}
