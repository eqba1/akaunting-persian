<?php

namespace App\Models\Sale;

use App\Abstracts\Model;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Utilities\PostalLabels;

class PostalLabel extends Model
{
    protected $table = 'postal_labels';

    /**
     * Attributes that should be mass-assignable.
     *
     * @var array
     */
    protected $fillable = [
        'company_id',
        'contact_id',
        'document_id',
        'template',
        'reference',
        'sender_name',
        'sender_phone',
        'sender_address',
        'sender_city',
        'sender_state',
        'sender_zip_code',
        'receiver_name',
        'receiver_phone',
        'receiver_address',
        'receiver_city',
        'receiver_state',
        'receiver_zip_code',
        'notes',
        'created_from',
        'created_by',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'deleted_at' => 'datetime',
    ];

    /**
     * Sortable columns.
     *
     * @var array
     */
    public $sortable = ['receiver_name', 'receiver_city', 'reference', 'template', 'created_at'];

    public const SENDER_FIELDS = ['sender_name', 'sender_phone', 'sender_address', 'sender_city', 'sender_state', 'sender_zip_code'];

    public const RECEIVER_FIELDS = ['receiver_name', 'receiver_phone', 'receiver_address', 'receiver_city', 'receiver_state', 'receiver_zip_code'];

    public function contact()
    {
        return $this->belongsTo(Contact::class)->withDefault(['name' => trans('general.na')]);
    }

    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Receiver attributes taken from a customer.
     */
    public static function receiverFromContact(Contact $contact): array
    {
        return [
            'contact_id' => $contact->id,
            'receiver_name' => $contact->name,
            'receiver_phone' => $contact->phone,
            'receiver_address' => $contact->address,
            'receiver_city' => $contact->city,
            'receiver_state' => $contact->state,
            'receiver_zip_code' => $contact->zip_code,
        ];
    }

    /**
     * Receiver attributes taken from an invoice; the invoice keeps its own copy of the customer's address.
     */
    public static function receiverFromDocument(Document $document): array
    {
        return [
            'contact_id' => $document->contact_id,
            'document_id' => $document->id,
            'reference' => $document->order_number ?: $document->document_number,
            'receiver_name' => $document->contact_name,
            'receiver_phone' => $document->contact_phone,
            'receiver_address' => $document->contact_address,
            'receiver_city' => $document->contact_city,
            'receiver_state' => $document->contact_state,
            'receiver_zip_code' => $document->contact_zip_code,
        ];
    }

    /**
     * An unsaved label for a customer, with the sender from the settings.
     */
    public static function makeForContact(Contact $contact): static
    {
        return new static(PostalLabels::sender() + static::receiverFromContact($contact));
    }

    /**
     * An unsaved label for an invoice, with the sender from the settings.
     */
    public static function makeForDocument(Document $document): static
    {
        $label = new static(PostalLabels::sender() + static::receiverFromDocument($document));

        $label->setRelation('document', $document);

        return $label;
    }

    public function getTemplateNameAttribute(): string
    {
        return PostalLabels::templateName($this->template ?: PostalLabels::defaultTemplate());
    }

    public function getSenderFullAddressAttribute(): string
    {
        return PostalLabels::formatAddress($this->sender_state, $this->sender_city, $this->sender_address);
    }

    public function getReceiverFullAddressAttribute(): string
    {
        return PostalLabels::formatAddress($this->receiver_state, $this->receiver_city, $this->receiver_address);
    }

    /**
     * The date printed as the order date: the invoice date when the label belongs to an invoice.
     */
    public function getOrderDateAttribute(): string
    {
        $date = $this->document?->issued_at ?? $this->created_at ?? now();

        return company_date($date);
    }

    /**
     * Get the line actions.
     *
     * @return array
     */
    public function getLineActionsAttribute()
    {
        $actions = [];

        $actions[] = [
            'title' => trans('general.print'),
            'icon' => 'print',
            'url' => route('postal-labels.print', $this->id),
            'permission' => 'read-sales-postal-labels',
            'attributes' => [
                'id' => 'index-line-actions-print-postal-label-' . $this->id,
                'target' => '_blank',
            ],
        ];

        $actions[] = [
            'title' => trans('general.download_pdf'),
            'icon' => 'picture_as_pdf',
            'url' => route('postal-labels.pdf', $this->id),
            'permission' => 'read-sales-postal-labels',
            'attributes' => [
                'id' => 'index-line-actions-pdf-postal-label-' . $this->id,
                'target' => '_blank',
            ],
        ];

        $actions[] = [
            'title' => trans('general.edit'),
            'icon' => 'edit',
            'url' => route('postal-labels.edit', $this->id),
            'permission' => 'update-sales-postal-labels',
            'attributes' => [
                'id' => 'index-line-actions-edit-postal-label-' . $this->id,
            ],
        ];

        $actions[] = [
            'type' => 'delete',
            'icon' => 'delete',
            'title' => trans('general.title.delete', ['type' => trans_choice('postal_labels.postal_labels', 1)]),
            'route' => 'postal-labels.destroy',
            'model-name' => 'receiver_name',
            'permission' => 'delete-sales-postal-labels',
            'attributes' => [
                'id' => 'index-line-actions-delete-postal-label-' . $this->id,
            ],
            'model' => $this,
        ];

        return $actions;
    }
}
