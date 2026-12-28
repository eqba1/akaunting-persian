<?php

namespace App\Http\Controllers\Api\Sales;

use App\Abstracts\Http\ApiController;
use App\Http\Requests\Sale\PostalLabel as Request;
use App\Http\Resources\Sale\PostalLabel as Resource;
use App\Jobs\Sale\CreatePostalLabels;
use App\Jobs\Sale\DeletePostalLabel;
use App\Jobs\Sale\UpdatePostalLabel;
use App\Models\Document\Document;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels as Labels;
use Illuminate\Http\Request as HttpRequest;

class PostalLabels extends ApiController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function ($request, $next) {
            if (! Labels::enabled()) {
                return response()->json(['message' => trans('postal_labels.messages.disabled'), 'status_code' => 403], 403);
            }

            return $next($request);
        });

        $this->middleware('permission:read-sales-postal-labels')->only('pdf', 'pdfSelected', 'document', 'templates');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $labels = PostalLabel::collect(['created_at' => 'desc']);

        return Resource::collection($labels);
    }

    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(PostalLabel $postal_label)
    {
        return new Resource($postal_label);
    }

    /**
     * Creates one label per customer in contact_ids, per invoice in document_ids and one for receiver_name.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function store(Request $request)
    {
        $labels = $this->dispatch(new CreatePostalLabels($request));

        $location = $labels->count() === 1 ? route('api.postal-labels.show', $labels->first()->id) : route('api.postal-labels.index');

        return $this->created($location, Resource::collection($labels));
    }

    /**
     * Update the specified resource in storage.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(PostalLabel $postal_label, Request $request)
    {
        $postal_label = $this->dispatch(new UpdatePostalLabel($postal_label, $request));

        return new Resource($postal_label->fresh());
    }

    /**
     * Remove the specified resource from storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function destroy(PostalLabel $postal_label)
    {
        $this->dispatch(new DeletePostalLabel($postal_label));

        return $this->noContent();
    }

    /**
     * @return \Illuminate\Http\JsonResponse
     */
    public function templates()
    {
        $templates = [];

        foreach (Labels::TEMPLATES as $key => $config) {
            $templates[] = [
                'key' => $key,
                'name' => Labels::templateName($key),
                'per_page' => $config['per_page'],
                'paper' => $config['paper'],
                'default' => $key === Labels::defaultTemplate(),
            ];
        }

        return response()->json(['data' => $templates]);
    }

    public function pdf(PostalLabel $postal_label, HttpRequest $request)
    {
        $labels = collect([$postal_label]);

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    /**
     * Several labels in one PDF: ?ids=1,2,3
     */
    public function pdfSelected(HttpRequest $request)
    {
        $ids = array_filter(explode(',', (string) $request->get('ids')), 'is_numeric');

        $labels = PostalLabel::whereIn('id', $ids)->orderBy('id')->get();

        if ($labels->isEmpty()) {
            $this->errorNotFound();
        }

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }

    /**
     * The label of an invoice with the default template, without saving it.
     */
    public function document(Document $document, HttpRequest $request)
    {
        if ($document->type !== Document::INVOICE_TYPE) {
            $this->errorNotFound();
        }

        $labels = collect([PostalLabel::makeForDocument($document)]);

        return Labels::pdf($labels, $request->get('template'))->download(Labels::fileName($labels));
    }
}
