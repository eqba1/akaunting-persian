<?php

namespace App\Http\Requests\Sale;

use App\Abstracts\Http\FormRequest;
use App\Utilities\PostalLabels;

class PostalLabel extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $updating = in_array($this->getMethod(), ['PATCH', 'PUT']);

        $rules = [
            'template' => 'nullable|string|in:' . implode(',', array_keys(PostalLabels::TEMPLATES)),
            'reference' => 'nullable|string|max:191',
            'notes' => 'nullable|string',
            'sender_name' => 'nullable|string|max:191',
            'sender_phone' => 'nullable|string|max:191',
            'sender_address' => 'nullable|string',
            'sender_city' => 'nullable|string|max:191',
            'sender_state' => 'nullable|string|max:191',
            'sender_zip_code' => 'nullable|string|max:191',
            'receiver_phone' => 'nullable|string|max:191',
            'receiver_address' => 'nullable|string',
            'receiver_city' => 'nullable|string|max:191',
            'receiver_state' => 'nullable|string|max:191',
            'receiver_zip_code' => 'nullable|string|max:191',
        ];

        if ($updating) {
            $rules['receiver_name'] = 'required|string|max:191';

            return $rules;
        }

        // A new request needs at least one receiver: customers, invoices or a name typed in.
        $rules['contact_ids'] = 'nullable|array|required_without_all:document_ids,receiver_name';
        $rules['contact_ids.*'] = 'integer';
        $rules['document_ids'] = 'nullable|array';
        $rules['document_ids.*'] = 'integer';
        $rules['contact_id'] = 'nullable|integer';
        $rules['receiver_name'] = 'nullable|string|max:191';

        return $rules;
    }

    public function messages()
    {
        return [
            'contact_ids.required_without_all' => trans('postal_labels.messages.receiver_required'),
        ];
    }
}
