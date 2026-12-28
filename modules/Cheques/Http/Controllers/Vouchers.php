<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Models\Setting\Currency;
use Illuminate\Http\Request as HttpRequest;
use Modules\Cheques\Http\Requests\Voucher as Request;
use Modules\Cheques\Jobs\CreateVoucher;
use Modules\Cheques\Jobs\DeleteVoucher;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Models\Voucher;
use Modules\Cheques\Support\Lookups;

class Vouchers extends Controller
{
    public function index(HttpRequest $request)
    {
        $type = $request->get('type') === Voucher::PAYMENT ? Voucher::PAYMENT : Voucher::RECEIPT;

        $vouchers = Voucher::with('contact', 'account')
            ->where('type', $type)
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate((int) setting('default.list_limit', 25))
            ->withQueryString();

        return view('cheques::vouchers.index', compact('vouchers', 'type'));
    }

    public function create(HttpRequest $request)
    {
        $type = $request->get('type') === Voucher::PAYMENT ? Voucher::PAYMENT : Voucher::RECEIPT;

        $contacts = Contact::enabled()
            ->whereIn('type', ['customer', 'vendor'])
            ->orderBy('name')
            ->get();

        $contact = $request->get('contact_id') ? $contacts->firstWhere('id', (int) $request->get('contact_id')) : null;

        $currency_code = $request->get('currency_code', $contact->currency_code ?? default_currency());
        $currencies = Currency::enabled()->orderBy('name')->pluck('name', 'code');

        $documents = collect();
        $leaves = collect();
        $in_hand = collect();

        if ($contact) {
            $documents = Document::where('type', $type === Voucher::RECEIPT ? Document::INVOICE_TYPE : Document::BILL_TYPE)
                ->where('contact_id', $contact->id)
                ->where('currency_code', $currency_code)
                ->whereNotIn('status', ['paid', 'cancelled'])
                ->orderBy('due_at')
                ->get()
                ->each(fn ($document) => $document->open_amount = round($document->amount - $document->paid, 4));
        }

        if ($type === Voucher::PAYMENT) {
            $leaves = ChequeLeaf::with('book.account')
                ->unused()
                ->whereHas('book.account', fn ($query) => $query->where('currency_code', $currency_code))
                ->orderBy('book_id')
                ->orderBy('serial_number')
                ->get();

            $in_hand = Cheque::received()
                ->where('status', Cheque::IN_HAND)
                ->where('currency_code', $currency_code)
                ->with('contact')
                ->orderBy('due_at')
                ->get();
        }

        $cash_boxes = Lookups::accountOptions();
        $banks = Lookups::accountOptions('bank');
        $number = \Modules\Cheques\Support\Numbers::nextVoucher($type);

        return view('cheques::vouchers.create', compact(
            'type', 'contacts', 'contact', 'currency_code', 'currencies', 'documents', 'leaves', 'in_hand', 'cash_boxes', 'banks', 'number'
        ));
    }

    public function store(Request $request)
    {
        $response = $this->ajaxDispatch(new CreateVoucher($request));

        if ($response['success']) {
            flash(trans('messages.success.created', ['type' => trans('cheques::general.voucher_types.' . $request->get('type'))]))->success();

            return redirect()->route('cheques.vouchers.show', $response['data']->id);
        }

        flash($response['message'])->error()->important();

        return redirect()->back()->withInput();
    }

    public function show(Voucher $voucher)
    {
        $voucher->load([
            'contact', 'account', 'transfer_account', 'allocations.document', 'cheques.location',
            'voucher_transactions.transaction.account', 'voucher_transactions.document', 'voucher_transactions.cheque',
        ]);

        $spent = Cheque::whereIn('id', $voucher->voucher_transactions->where('method', 'spent_cheque')->pluck('cheque_id')->unique())->get();

        return view('cheques::vouchers.show', compact('voucher', 'spent'));
    }

    public function destroy(Voucher $voucher)
    {
        $type = $voucher->type;

        $response = $this->ajaxDispatch(new DeleteVoucher($voucher));

        if ($response['success']) {
            flash(trans('messages.success.deleted', ['type' => $voucher->number]))->success();

            return redirect()->route('cheques.vouchers.index', ['type' => $type]);
        }

        flash($response['message'])->error()->important();

        return redirect()->route('cheques.vouchers.show', $voucher->id);
    }
}
