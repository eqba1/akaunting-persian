<?php

namespace Modules\Cheques\Http\Controllers;

use App\Abstracts\Http\Controller;
use Modules\Cheques\Http\Requests\ChequeBook as Request;
use Modules\Cheques\Jobs\CreateChequeBook;
use Modules\Cheques\Jobs\DeleteChequeBook;
use Modules\Cheques\Jobs\VoidLeaf;
use Modules\Cheques\Models\ChequeBook;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Support\Lookups;

class ChequeBooks extends Controller
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware('permission:update-cheques-cheque-books')->only('voidLeaf');
    }

    public function index()
    {
        $books = ChequeBook::with('account')
            ->withCount([
                'leaves as unused_count' => fn ($q) => $q->where('status', ChequeLeaf::UNUSED),
                'leaves as used_count' => fn ($q) => $q->where('status', ChequeLeaf::USED),
                'leaves as void_count' => fn ($q) => $q->where('status', ChequeLeaf::VOID),
            ])
            ->orderByDesc('received_at')
            ->paginate((int) setting('default.list_limit', 25));

        return view('cheques::books.index', compact('books'));
    }

    public function create()
    {
        $banks = Lookups::accountOptions('bank');

        return view('cheques::books.create', compact('banks'));
    }

    public function store(Request $request)
    {
        $response = $this->ajaxDispatch(new CreateChequeBook($request));

        if ($response['success']) {
            flash(trans('messages.success.created', ['type' => trans_choice('cheques::general.books', 1)]))->success();

            return redirect()->route('cheques.cheque-books.show', $response['data']->id);
        }

        flash($response['message'])->error()->important();

        return redirect()->back()->withInput();
    }

    public function show(ChequeBook $cheque_book)
    {
        $book = $cheque_book->load('account', 'leaves.cheque.contact');

        return view('cheques::books.show', compact('book'));
    }

    public function destroy(ChequeBook $cheque_book)
    {
        $response = $this->ajaxDispatch(new DeleteChequeBook($cheque_book));

        if ($response['success']) {
            flash(trans('messages.success.deleted', ['type' => trans_choice('cheques::general.books', 1)]))->success();

            return redirect()->route('cheques.cheque-books.index');
        }

        flash($response['message'])->error()->important();

        return redirect()->route('cheques.cheque-books.show', $cheque_book->id);
    }

    public function voidLeaf(ChequeLeaf $leaf)
    {
        $response = $this->ajaxDispatch(new VoidLeaf($leaf));

        if ($response['success']) {
            flash(trans('cheques::general.messages.leaf_voided', ['number' => $leaf->serial_number]))->success();
        } else {
            flash($response['message'])->error()->important();
        }

        return redirect()->route('cheques.cheque-books.show', $leaf->book_id);
    }
}
