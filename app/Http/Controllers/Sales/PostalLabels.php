<?php

namespace App\Http\Controllers\Sales;

use App\Abstracts\Http\Controller;
use App\Http\Requests\Sale\PostalLabel as Request;
use App\Jobs\Sale\CreatePostalLabels;
use App\Jobs\Sale\DeletePostalLabel;
use App\Jobs\Sale\UpdatePostalLabel;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels as Labels;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Collection;

class PostalLabels extends Controller
{
    public function __construct()
    {
        parent::__construct();

        // The screens exist only while postal labels are turned on in the settings.
        $this->middleware(function ($request, $next) {
            if (! Labels::enabled()) {
                if ($request->expectsJson()) {
                    return response()->json(['success' => false, 'error' => true, 'message' => trans('postal_labels.messages.disabled')], 403);
                }

                flash(trans('postal_labels.messages.disabled'))->warning()->important();

                return redirect()->route('dashboard');
            }

            return $next($request);
        });

        $this->middleware('permission:read-sales-postal-labels')->only('print', 'pdf', 'printSelected', 'pdfSelected', 'invoice', 'customer');
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        $postal_labels = PostalLabel::with('document')->collect(['created_at' => 'desc']);

        $created = collect(session('postal_labels_created', []))->filter()->implode(',');

        return $this->response('sales.postal_labels.index', compact('postal_labels', 'created'));
    }

    /**
     * Show the form for viewing the specified resource.
     *
     * @return Response
     */
    public function show(PostalLabel $postal_label)
    {
        return redirect()->route('postal-labels.edit', $postal_label->id);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create(HttpRequest $request)
    {
        $customers = Contact::customer()->enabled()->orderBy('name')->pluck('name', 'id');

        $selected = array_values(array_filter((array) $request->get('contact_ids', []), 'is_numeric'));

        $templates = Labels::templates();

        $template = Labels::defaultTemplate();

        return view('sales.postal_labels.create', compact('customers', 'selected', 'templates', 'template'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  Request  $request
     *
     * @return Response
     */
    public function store(Request $request)
    {
        $response = $this->ajaxDispatch(new CreatePostalLabels($request));

        if ($response['success']) {
            $labels = $response['data'];

            session()->flash('postal_labels_created', $labels->pluck('id')->all());

            $response['redirect'] = route('postal-labels.index');

            flash(trans('postal_labels.messages.created', ['count' => $labels->count()]))->success();
        } else {
            $response['redirect'] = route('postal-labels.create');

            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @return Response
     */
    public function edit(PostalLabel $postal_label)
    {
        $templates = Labels::templates();

        return view('sales.postal_labels.edit', compact('postal_label', 'templates'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @return Response
     */
    public function update(PostalLabel $postal_label, Request $request)
    {
        $response = $this->ajaxDispatch(new UpdatePostalLabel($postal_label, $request));

        if ($response['success']) {
            $response['redirect'] = route('postal-labels.index');

            flash(trans('messages.success.updated', ['type' => $postal_label->receiver_name]))->success();
        } else {
            $response['redirect'] = route('postal-labels.edit', $postal_label->id);

            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return Response
     */
    public function destroy(PostalLabel $postal_label)
    {
        $response = $this->ajaxDispatch(new DeletePostalLabel($postal_label));

        $response['redirect'] = route('postal-labels.index');

        if ($response['success']) {
            flash(trans('messages.success.deleted', ['type' => $postal_label->receiver_name]))->success();
        } else {
            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    public function print(PostalLabel $postal_label, HttpRequest $request)
    {
        return Labels::html(collect([$postal_label]), $request->get('template'));
    }

    public function pdf(PostalLabel $postal_label, HttpRequest $request)
    {
        $labels = collect([$postal_label]);

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    /**
     * Prints several labels on shared sheets: ?ids=1,2,3
     */
    public function printSelected(HttpRequest $request)
    {
        return Labels::html($this->selected($request), $request->get('template'));
    }

    public function pdfSelected(HttpRequest $request)
    {
        $labels = $this->selected($request);

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    /**
     * Several labels in one PDF through a signed, expiring link handed out by the MCP tools.
     */
    public function signedPdf(string $ids, ?string $template = null)
    {
        $labels = PostalLabel::with('document')->whereIn('id', explode(',', $ids))->orderBy('id')->get();

        abort_if($labels->isEmpty(), 404);

        return Labels::pdf($labels, $template)->download(Labels::fileName($labels));
    }

    /**
     * The label of an invoice, made from the invoice's customer details with the default template.
     */
    public function invoice(Document $invoice, HttpRequest $request)
    {
        abort_unless($invoice->type === Document::INVOICE_TYPE, 404);

        $labels = collect([PostalLabel::makeForDocument($invoice)]);

        if ($request->get('output') === 'print') {
            return Labels::html($labels, $request->get('template'));
        }

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    /**
     * The label of a customer, without saving it.
     */
    public function customer(Contact $customer, HttpRequest $request)
    {
        $labels = collect([PostalLabel::makeForContact($customer)]);

        if ($request->get('output') === 'print') {
            return Labels::html($labels, $request->get('template'));
        }

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    protected function selected(HttpRequest $request): Collection
    {
        $ids = array_filter(explode(',', (string) $request->get('ids')), 'is_numeric');

        $labels = PostalLabel::with('document')->whereIn('id', $ids)->orderBy('id')->get();

        abort_if($labels->isEmpty(), 404);

        return $labels;
    }
}
