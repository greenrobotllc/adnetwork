<?php

namespace App\Http\Requests;

use App\Support\PublicUrl;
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
            'callback_url' => ['nullable', 'url:https', 'max:2048', function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && $value !== '' && PublicUrl::check($value, (bool) config('adnetwork.reward_callbacks_allow_private')) === null) {
                    $fail('The callback must be an https URL on a public address (no private, local or reserved IPs, default port).');
                }
            }],
        ];
    }
}
