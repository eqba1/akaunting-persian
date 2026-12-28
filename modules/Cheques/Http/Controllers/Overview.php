<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Models\Common\Contact;
use App\Utilities\Date;
use App\Utilities\Jalali;
use Illuminate\Http\Request;
use Modules\Cheques\Models\BankDetail;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Support\Dates;
use Modules\Cheques\Support\Lookups;

/**
 * M-01..M-06: مرور عملیات بانکی
 */
class Overview extends Controller
{
    public function index(Request $request)
    {
        $from = Dates::toGregorian($request->get('from') ?: (Jalali::isActive() ? Jalali::startOfYearFor(Date::today()) : Date::today()->startOfYear())->toDateString());
        $to = Dates::toGregorian($request->get('to') ?: Date::today()->toDateString());
        $tab = in_array($request->get('tab'), ['banks', 'cash', 'contacts', 'received', 'issued'], true) ? $request->get('tab') : 'banks';

        $data = match ($tab) {
            'banks' => $this->accounts('bank', $from, $to),
            'cash' => $this->accounts('cash', $from, $to),
            'contacts' => $this->contacts(),
            'received' => $this->byStatus(Cheque::RECEIVED, $from, $to),
            'issued' => $this->byStatus(Cheque::ISSUED, $from, $to),
        };

        return view('cheques::overview.index', compact('from', 'to', 'tab', 'data'));
    }

    /**
     * Rows grouped by currency with totals (M-02..M-04).
     */
    protected function accounts(string $kind, string $from, string $to): array
    {
        $details = BankDetail::pluck('blocked_amount', 'account_id');

        $payable = Cheque::issued()->where('status', Cheque::OUTSTANDING)
            ->selectRaw('location_account_id, SUM(amount) as total')->groupBy('location_account_id')->pluck('total', 'location_account_id');

        $in_collection = Cheque::received()->where('status', Cheque::DEPOSITED)
            ->selectRaw('location_account_id, SUM(amount) as total')->groupBy('location_account_id')->pluck('total', 'location_account_id');

        $groups = [];

        foreach (Lookups::accounts($kind) as $account) {
            $opening = $account->opening_balance
                + $account->income_transactions()->whereDate('paid_at', '<', $from)->sum('amount')
                - $account->expense_transactions()->whereDate('paid_at', '<', $from)->sum('amount');

            $receipts = (float) $account->income_transactions()->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)->sum('amount');
            $payments = (float) $account->expense_transactions()->whereDate('paid_at', '>=', $from)->whereDate('paid_at', '<=', $to)->sum('amount');

            $row = [
                'id' => $account->id,
                'number' => $account->number,
                'name' => $account->name,
                'opening' => $opening,
                'receipts' => $receipts,
                'payments' => $payments,
                'balance' => $opening + $receipts - $payments,
                'blocked' => (float) ($details[$account->id] ?? 0),
                'payable' => (float) ($payable[$account->id] ?? 0),
                'in_collection' => (float) ($in_collection[$account->id] ?? 0),
            ];

            $groups[$account->currency_code]['rows'][] = $row;

            foreach (['opening', 'receipts', 'payments', 'balance', 'blocked', 'payable', 'in_collection'] as $key) {
                $groups[$account->currency_code]['totals'][$key] = ($groups[$account->currency_code]['totals'][$key] ?? 0) + $row[$key];
            }
        }

        return $groups;
    }

    /**
     * M-05: open cheques per counterparty.
     */
    protected function contacts(): array
    {
        $open_received = [Cheque::IN_HAND, Cheque::DEPOSITED];

        $rows = Cheque::selectRaw('contact_id, currency_code, direction, status, COUNT(*) as cnt, SUM(amount) as total')
            ->whereIn('status', array_merge($open_received, [Cheque::BOUNCED, Cheque::OUTSTANDING]))
            ->groupBy('contact_id', 'currency_code', 'direction', 'status')
            ->get();

        $names = Contact::whereIn('id', $rows->pluck('contact_id')->unique())->pluck('name', 'id');

        $groups = [];

        foreach ($rows as $row) {
            $key = $row->direction === Cheque::ISSUED ? 'issued' : ($row->status === Cheque::BOUNCED ? 'bounced' : 'received');

            $item = &$groups[$row->currency_code]['rows'][$row->contact_id];
            $item['name'] = $names[$row->contact_id] ?? trans('general.na');
            $item[$key] = ($item[$key] ?? 0) + (float) $row->total;
            $item[$key . '_count'] = ($item[$key . '_count'] ?? 0) + (int) $row->cnt;

            $groups[$row->currency_code]['totals'][$key] = ($groups[$row->currency_code]['totals'][$key] ?? 0) + (float) $row->total;
            unset($item);
        }

        return $groups;
    }

    /**
     * M-06: totals per status, overall and due inside the period.
     */
    protected function byStatus(string $direction, string $from, string $to): array
    {
        $all = Cheque::where('direction', $direction)
            ->selectRaw('currency_code, status, COUNT(*) as cnt, SUM(amount) as total')
            ->groupBy('currency_code', 'status')
            ->get();

        $period = Cheque::where('direction', $direction)
            ->whereDate('due_at', '>=', $from)
            ->whereDate('due_at', '<=', $to)
            ->selectRaw('currency_code, status, SUM(amount) as total')
            ->groupBy('currency_code', 'status')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->currency_code . '.' . $row->status => (float) $row->total]);

        $groups = [];

        foreach ($all as $row) {
            $groups[$row->currency_code]['rows'][$row->status] = [
                'count' => (int) $row->cnt,
                'total' => (float) $row->total,
                'period' => $period[$row->currency_code . '.' . $row->status] ?? 0,
            ];
        }

        return $groups;
    }
}
