<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WidgetRequest extends FormRequest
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
            'sid' => [$this->isMethod('post') ? 'required' : 'prohibited', 'uuid'],
            'format' => [$this->isMethod('post') ? 'nullable' : 'prohibited', 'in:banner,rewarded'],
            // Rewarded units only (ignored for banners).
            'reward_type' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_ -]+$/'],
            'reward_amount' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'rewards_per_device_per_day' => ['nullable', 'integer', 'min:1', 'max:500'],
            'callback_url' => ['nullable', 'url:https', 'max:2048'],
        ];
    }
}
