<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create / update an ad creative. Ownership is checked in the controller.
 */
class AdRequest extends FormRequest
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
        $creating = $this->isMethod('post');
        $campaign = $creating
            ? Campaign::find((string) $this->input('campaign_id'))
            : $this->route('ad')?->campaign;
        $rewarded = (bool) $campaign?->isRewarded();

        $rules = [
            'campaign_id' => [$creating ? 'required' : 'prohibited', 'uuid'],
            // Only http(s) destinations: blocks javascript:/data: URLs in ad links.
            'url' => ['required', 'string', 'max:500', 'url:http,https'],
            'headline' => ['required', 'string', 'min:3', 'max:100'],
            'brand_name' => ['required', 'string', 'min:2', 'max:100'],
            // Raster images only (no SVG), size and dimension limited.
            'image' => [
                $creating && ! $rewarded ? 'required' : 'nullable',
                'file',
                'image', // excludes SVG by default
                'mimes:jpg,jpeg,png,gif,webp',
                'max:'.config('adnetwork.max_image_kb', 2048),
                'dimensions:max_width=4000,max_height=4000',
            ],
        ];

        if ($rewarded) {
            $rules += [
                // Rewarded creative: a video (H.264/HEVC mp4, webm, mov) or a still image.
                'media' => [$creating ? 'required' : 'nullable', 'file', 'max:'.config('adnetwork.max_media_kb', 102400),
                    'mimetypes:video/mp4,video/webm,video/quicktime,image/png,image/jpeg,image/webp,image/gif'],
                'duration_seconds' => ['required', 'integer', 'min:5', 'max:120'],
                'min_view_seconds' => ['required', 'integer', 'min:0', 'max:120', 'lte:duration_seconds'],
                'body' => ['nullable', 'string', 'max:200'],
                'cta' => ['nullable', 'string', 'max:25'],
                // Optional per-platform destinations (store pages); http(s) only, like url.
                'url_ios' => ['nullable', 'string', 'max:500', 'url:http,https'],
                'url_android' => ['nullable', 'string', 'max:500', 'url:http,https'],
                'url_macos' => ['nullable', 'string', 'max:500', 'url:http,https'],
                'url_windows' => ['nullable', 'string', 'max:500', 'url:http,https'],
            ];
        }

        return $rules;
    }
}
