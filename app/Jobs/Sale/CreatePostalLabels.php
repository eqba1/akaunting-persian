<?php

namespace App\Jobs\Sale;

use App\Abstracts\Job;
use App\Interfaces\Job\HasOwner;
use App\Interfaces\Job\HasSource;
use App\Interfaces\Job\ShouldCreate;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels;
use Illuminate\Support\Collection;

/**
 * Creates one label per selected customer or invoice, plus one for a receiver typed in by hand.
 */
class CreatePostalLabels extends Job implements HasOwner, HasSource, ShouldCreate
{
    public function handle(): Collection
    {
        $labels = collect();

        \DB::transaction(function () use (&$labels) {
            $common = $this->commonAttributes();

            foreach ($this->contacts() as $contact) {
                $labels->push(PostalLabel::create(array_merge($common, PostalLabel::receiverFromContact($contact), $this->reference())));
            }

            foreach ($this->documents() as $document) {
                $labels->push(PostalLabel::create(array_merge($common, PostalLabel::receiverFromDocument($document), $this->reference())));
            }

            if ($this->request->filled('receiver_name')) {
                $labels->push(PostalLabel::create(array_merge($common, $this->request->only(PostalLabel::RECEIVER_FIELDS), [
                    'contact_id' => $this->request->get('contact_id'),
                    'reference' => $this->request->get('reference'),
                ])));
            }
        });

        return $labels;
    }

    /**
     * Sender, template and notes shared by every label; sender fields left empty come from the settings.
     */
    protected function commonAttributes(): array
    {
        $sender = PostalLabels::sender();

        foreach (PostalLabel::SENDER_FIELDS as $field) {
            if ($this->request->filled($field)) {
                $sender[$field] = $this->request->get($field);
            }
        }

        $template = $this->request->get('template');

        return array_merge($sender, [
            'company_id' => $this->request->get('company_id', company_id()),
            'template' => PostalLabels::isTemplate($template) ? $template : null,
            'notes' => $this->request->get('notes'),
            'created_from' => $this->request->get('created_from'),
            'created_by' => $this->request->get('created_by'),
        ]);
    }

    /** A reference typed in the form wins over the invoice number. */
    protected function reference(): array
    {
        return $this->request->filled('reference') ? ['reference' => $this->request->get('reference')] : [];
    }

    protected function contacts(): Collection
    {
        $ids = array_filter((array) $this->request->get('contact_ids', []));

        if (empty($ids)) {
            return collect();
        }

        return Contact::customer()->whereIn('id', $ids)->get();
    }

    protected function documents(): Collection
    {
        $ids = array_filter((array) $this->request->get('document_ids', []));

        if (empty($ids)) {
            return collect();
        }

        return Document::invoice()->whereIn('id', $ids)->get();
    }
}
