<?php

namespace App\Http\Resources\Sale;

use App\Http\Resources\Auth\Owner;
use App\Utilities\PostalLabels;
use Illuminate\Http\Resources\Json\JsonResource;

class PostalLabel extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return array|\Illuminate\Contracts\Support\Arrayable|\JsonSerializable
     */
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'contact_id' => $this->contact_id,
            'document_id' => $this->document_id,
            'template' => $this->template ?: PostalLabels::defaultTemplate(),
            'reference' => $this->reference,
            'sender' => [
                'name' => $this->sender_name,
                'phone' => $this->sender_phone,
                'address' => $this->sender_address,
                'city' => $this->sender_city,
                'state' => $this->sender_state,
                'zip_code' => $this->sender_zip_code,
            ],
            'receiver' => [
                'name' => $this->receiver_name,
                'phone' => $this->receiver_phone,
                'address' => $this->receiver_address,
                'city' => $this->receiver_city,
                'state' => $this->receiver_state,
                'zip_code' => $this->receiver_zip_code,
            ],
            'notes' => $this->notes,
            'pdf_url' => $this->id ? route('api.postal-labels.pdf', $this->id) : null,
            'created_at' => $this->created_at ? $this->created_at->toIso8601String() : '',
            'updated_at' => $this->updated_at ? $this->updated_at->toIso8601String() : '',
            'created_from' => $this->created_from,
            'owner' => Owner::from($this->owner),
        ];
    }
}
