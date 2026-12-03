<?php

namespace App\Http\Requests;

use App\Models\Site;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:191'],
            'url' => ['required', 'string', 'max:191', 'url:http,https'],
            'platform' => ['required', Rule::in(array_keys(Site::PLATFORMS))],
            'exchange_mode' => ['sometimes', 'required', Rule::in(array_keys(Site::EXCHANGE_MODES))],
        ];
    }
}
