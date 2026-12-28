<?php

namespace App\Http\Requests\Auth;

use App\Abstracts\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApiKey extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $enabled = in_array($this->getMethod(), ['PATCH', 'PUT']) ? 'integer|boolean' : 'nullable';

        $company_id = (int) $this->request->get('company_id', company_id());

        return [
            'name' => 'required|string|max:191',

            // The key acts as this user, so they must actually belong to the
            // company the key is scoped to -- otherwise a key could be minted
            // that grants access its user does not have.
            'user_id' => [
                'required',
                'integer',
                Rule::exists('user_companies', 'user_id')->where('company_id', $company_id),
            ],

            'expires_at' => 'nullable|date',
            'mcp_scope' => 'nullable|string|in:none,read,write',
            'enabled' => $enabled,
        ];
    }

    public function messages()
    {
        return [
            'user_id.exists' => trans('api_keys.error.user_not_in_company'),
        ];
    }
}
