<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use App\Models\Common\Contact;
use Illuminate\Http\Request as HttpRequest;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Cheques\Exports\Cheques as Export;
use Modules\Cheques\Http\Requests\Operation as OperationRequest;
use Modules\Cheques\Jobs\ApplyOperation;
use Modules\Cheques\Jobs\UndoOperation;
use Modules\Cheques\Models\BankDetail;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Support\Dates;
use Modules\Cheques\Support\Lookups;

class Cheques extends Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware('permission:read-cheques-cheques')->only('search', 'export', 'printList', 'printCheque');
        $this->middleware('permission:update-cheques-cheques')->only('operate', 'undo');
    }

    /**
     * L-01..L-05
     */
    public function index(HttpRequest $request)
    {
        $direction = $this->direction($request);

        $query = $this->filtered($request, $direction);

        $totals = [
            'count' => (clone $query)->count(),
            'amount' => (clone $query)->selectRaw('currency_code, SUM(amount) as total')->groupBy('currency_code')->pluck('total', 'currency_code'),
        ];

        $cheques = $query->with('contact', 'holder', 'location', 'operations')
            ->orderBy('due_at')
            ->orderBy('id')
            ->paginate((int) setting('default.list_limit', 25))
            ->withQueryString();

        $statuses = $direction === Cheque::RECEIVED ? Cheque::RECEIVED_STATUSES : Cheque::ISSUED_STATUSES;
        $contacts = Contact::whereIn('type', ['customer', 'vendor'])->orderBy('name')->pluck('name', 'id');

        return view('cheques::cheques.index', compact('cheques', 'direction', 'statuses', 'contacts', 'totals'));
    }

    /**
     * L-07
     */
    public function search(HttpRequest $request)
    {
        $q = trim((string) $request->get('q'));

        if ($q === '') {
            return view('cheques::cheques.search');
        }

        $matches = Cheque::where('number', $q)->orWhere('sayad_id', $q)->get();

        if ($matches->count() === 1) {
            return redirect()->route('cheques.cheques.show', $matches->first()->id);
        }

        return redirect()->route('cheques.cheques.index', [
            'direction' => $matches->first()->direction ?? Cheque::RECEIVED,
            'q' => $q,
        ]);
    }

    public function export(HttpRequest $request)
    {
        $direction = $this->direction($request);

        $cheques = $this->filtered($request, $direction)->with('contact', 'holder', 'location')->orderBy('due_at')->get();

        return Excel::download(new Export($cheques), 'cheques-' . $direction . '.xlsx');
    }

    public function printList(HttpRequest $request)
    {
        $direction = $this->direction($request);

        $cheques = $this->filtered($request, $direction)->with('contact', 'holder', 'location')->orderBy('due_at')->get();

        return view('cheques::cheques.print_list', compact('cheques', 'direction'));
    }

    public function show(Cheque $cheque)
    {
        $cheque->load('contact', 'holder', 'location', 'voucher', 'leaf.book', 'operations.account', 'operations.contact', 'operations.voucher');

        $banks = Lookups::accountOptions('bank');
        $accounts = Lookups::accountOptions();

        return view('cheques::cheques.show', compact('cheque', 'banks', 'accounts'));
    }

    public function operate(Cheque $cheque, OperationRequest $request)
    {
        $response = $this->ajaxDispatch(new ApplyOperation($cheque, $request));

        if ($response['success']) {
            flash(trans('cheques::general.messages.operation_done', [
                'operation' => trans('cheques::general.operations.' . $request->get('type')),
                'number' => $cheque->number,
            ]))->success();
        } else {
            flash($response['message'])->error()->important();
        }

        return redirect()->route('cheques.cheques.show', $cheque->id);
    }

    public function undo(Cheque $cheque)
    {
        $response = $this->ajaxDispatch(new UndoOperation($cheque));

        if ($response['success']) {
            flash(trans('cheques::general.messages.undone', ['number' => $cheque->number]))->success();
        } else {
            flash($response['message'])->error()->important();
        }

        return redirect()->route('cheques.cheques.show', $cheque->id);
    }

    /**
     * B-04: print an issued cheque on the bank's blank leaf.
     */
    public function printCheque(Cheque $cheque)
    {
        abort_if($cheque->isReceived(), 404);

        $detail = BankDetail::where('account_id', $cheque->location_account_id)->first();
        $template = $detail?->print_template ?: 'default';

        return view('cheques::cheques.print_' . $template, compact('cheque'));
    }

    protected function direction(HttpRequest $request): string
    {
        return $request->get('direction') === Cheque::ISSUED ? Cheque::ISSUED : Cheque::RECEIVED;
    }

    protected function filtered(HttpRequest $request, string $direction)
    {
        $query = Cheque::where('direction', $direction);

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        if ($from = Dates::toGregorian($request->get('due_from'))) {
            $query->whereDate('due_at', '>=', $from);
        }

        if ($to = Dates::toGregorian($request->get('due_to'))) {
            $query->whereDate('due_at', '<=', $to);
        }

        if ($contact_id = $request->get('contact_id')) {
            $query->where(fn ($q) => $q->where('contact_id', $contact_id)->orWhere('holder_contact_id', $contact_id));
        }

        if ($bank = trim((string) $request->get('bank'))) {
            $query->where('bank_name', 'like', '%' . $bank . '%');
        }

        if ($currency = $request->get('currency_code')) {
            $query->where('currency_code', $currency);
        }

        if ($q = trim((string) $request->get('q'))) {
            $query->where(fn ($sub) => $sub->where('number', 'like', '%' . $q . '%')
                ->orWhere('sayad_id', 'like', '%' . $q . '%')
                ->orWhere('owner_name', 'like', '%' . $q . '%')
                ->orWhere('description', 'like', '%' . $q . '%'));
        }

        return $query;
    }
}
