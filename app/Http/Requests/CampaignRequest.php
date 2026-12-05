<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use App\Support\Countries;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create / update a campaign. Authorization (ownership) is done in the
 * controller via CampaignPolicy; this only validates input.
 */
class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        // Paid ads off: every new campaign is a rewarded exchange campaign, whatever was posted.
        if (! config('adnetwork.paid_ads') && ! $this->route('campaign') instanceof Campaign) {
            $this->merge(['format' => Campaign::FORMAT_REWARDED, 'funding' => Campaign::FUNDING_CREDITS]);
        }

        $this->mergeIfMissing([
            'funding' => Campaign::FUNDING_CASH,
            'start_mode' => 'immediately',
            'end_mode' => 'never',
            'country_mode' => 'all',
            'device_mode' => 'all',
            'os_mode' => 'all',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Exchange campaigns pay a fixed price in credits: no bid or budget.
        $money = $this->usesCredits() ? ['nullable'] : ['required', 'numeric', 'decimal:0,2'];

        return [
            'name' => ['required', 'string', 'max:191'],
            // Fixed at creation: banner (per click) or rewarded (per 1000 completed views).
            'format' => [$this->isMethod('post') ? 'nullable' : 'prohibited', Rule::in(['banner', 'rewarded'])],
            // Fixed at creation too. The form always posts cash on update, so it is not prohibited there.
            'funding' => ['required', Rule::in([Campaign::FUNDING_CASH, Campaign::FUNDING_CREDITS])],
            'bid_amount' => $this->usesCredits() ? $money : [...$money, 'min:0.01', 'max:1000'],
            'budget_amount' => $this->usesCredits() ? $money : [...$money, 'min:1', 'max:1000000'],

            'start_mode' => ['required', Rule::in(['immediately', 'specific'])],
            'start_date' => ['nullable', 'required_if:start_mode,specific', 'date_format:Y-m-d'],
            'end_mode' => ['required', Rule::in(['never', 'specific'])],
            'end_date' => ['nullable', 'required_if:end_mode,specific', 'date_format:Y-m-d'],

            'country_mode' => ['required', Rule::in(['all', 'include'])],
            'countries' => ['nullable', 'required_if:country_mode,include', 'array', 'max:250'],
            'countries.*' => ['string', Rule::in(Countries::codes())],

            'device_mode' => ['required', Rule::in(['all', 'specific'])],
            'devices' => ['nullable', 'required_if:device_mode,specific', 'array'],
            'devices.*' => ['string', Rule::in(['desktop', 'mobile', 'tablet'])],

            'os_mode' => ['required', Rule::in(['all', 'specific'])],
            'operating_systems' => ['nullable', 'array'],
            'operating_systems.*' => ['string', Rule::in(['android', 'ios', 'macos', 'windows'])],
        ];
    }

    /** The campaign being edited keeps its funding; a new one takes it from the form. */
    public function usesCredits(): bool
    {
        $existing = $this->route('campaign');

        return $existing instanceof Campaign
            ? $existing->usesCredits()
            : $this->input('funding') === Campaign::FUNDING_CREDITS;
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($this->usesCredits() && ! $this->route('campaign') instanceof Campaign
                && $this->input('format', Campaign::FORMAT_BANNER) !== Campaign::FORMAT_REWARDED) {
                $validator->errors()->add('funding', 'Exchange credits pay for rewarded campaigns only.');
            }

            if ($this->input('start_mode') === 'specific' && $this->input('end_mode') === 'specific'
                && $this->input('start_date') && $this->input('end_date')
                && $this->input('end_date') < $this->input('start_date')) {
                $validator->errors()->add('end_date', 'The end date must be on or after the start date.');
            }
        }];
    }

    /**
     * Validated input mapped onto Campaign columns (money in cents).
     *
     * @return array<string, mixed>
     */
    public function campaignAttributes(?Campaign $existing = null): array
    {
        $data = $this->validated();
        $credits = $this->usesCredits();
        $bid = $credits ? 0 : Money::toCents($data['bid_amount']);
        $format = $existing?->format ?? ($data['format'] ?? Campaign::FORMAT_BANNER);

        $startDate = match ($data['start_mode']) {
            'specific' => CarbonImmutable::createFromFormat('!Y-m-d', $data['start_date']),
            default => $existing?->start_date && $existing->start_date->isPast()
                ? $existing->start_date
                : now(),
        };

        $endDate = $data['end_mode'] === 'specific'
            ? CarbonImmutable::createFromFormat('!Y-m-d', $data['end_date'])->endOfDay()
            : null;

        $allCountries = $data['country_mode'] === 'all';
        $allDevices = $data['device_mode'] === 'all';
        $devices = $allDevices ? ['desktop', 'mobile', 'tablet'] : ($data['devices'] ?? []);
        $allOs = $allDevices || $data['os_mode'] === 'all';
        $os = $allOs ? ['android', 'ios', 'macos', 'windows'] : ($data['operating_systems'] ?? []);

        return [
            'name' => $data['name'],
            'format' => $format,
            'funding' => $credits ? Campaign::FUNDING_CREDITS : Campaign::FUNDING_CASH,
            // Rewarded: the bid is USD per 1000 completed views.
            'bid_cpm_micros' => $format === Campaign::FORMAT_REWARDED ? $bid * 10_000 : 0,
            'bid_amount' => $bid,
            'bid_range_low' => $bid,
            'bid_range_high' => $bid,
            'budget_amount' => $credits ? 0 : Money::toCents($data['budget_amount']),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'all_countries' => $allCountries,
            'countries' => $allCountries ? 'all' : implode(',', array_unique($data['countries'] ?? [])),
            'all_devices' => $allDevices,
            'desktop_enabled' => in_array('desktop', $devices, true),
            'mobile_enabled' => in_array('mobile', $devices, true),
            'tablet_enabled' => in_array('tablet', $devices, true),
            'all_operating_systems' => $allOs,
            'android_enabled' => in_array('android', $os, true),
            'ios_enabled' => in_array('ios', $os, true),
            'macos_enabled' => in_array('macos', $os, true),
            'windows_enabled' => in_array('windows', $os, true),
        ];
    }
}
