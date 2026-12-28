<?php

namespace App\Http\Middleware;

use Closure;

/**
 * Closes the customer routes of the offline payments module, in the portal and on signed links.
 *
 * Its confirm action records whatever the request says as a received payment, so a customer could mark
 * an invoice paid without paying. Customers declare cheques and transfers for review instead
 * (App\Http\Controllers\Portal\InvoicePaymentRequests). The module comes from composer, hence the block here.
 */
class BlockUnreviewedPayments
{
    public function handle($request, Closure $next)
    {
        abort_if($request->routeIs('portal.offline-payments.*', 'signed.offline-payments.*'), 404);

        return $next($request);
    }
}
