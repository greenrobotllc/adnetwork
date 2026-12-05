@php
    $startMode = old('start_mode', $campaign->exists && $campaign->start_date?->isFuture() ? 'specific' : 'immediately');
    $endMode = old('end_mode', $campaign->end_date ? 'specific' : 'never');
    $countryMode = old('country_mode', $campaign->all_countries ? 'all' : 'include');
    $selectedCountries = old('countries', $campaign->countryList());
    $deviceMode = old('device_mode', $campaign->all_devices ? 'all' : 'specific');
    $devices = old('devices', array_keys(array_filter([
        'desktop' => $campaign->desktop_enabled,
        'mobile' => $campaign->mobile_enabled,
        'tablet' => $campaign->tablet_enabled,
    ])));
    $funding = old('funding', $campaign->funding ?? \App\Models\Campaign::FUNDING_CASH);
    $osMode = old('os_mode', $campaign->all_operating_systems ? 'all' : 'specific');
    $operatingSystems = old('operating_systems', array_keys(array_filter([
        'android' => $campaign->android_enabled,
        'ios' => $campaign->ios_enabled,
        'macos' => $campaign->macos_enabled ?? true,
        'windows' => $campaign->windows_enabled ?? true,
    ])));
@endphp

@csrf

<div class="form-group">
    <label for="name" class="col-sm-3 control-label">Campaign Name</label>
    <div class="col-sm-9">
        <input type="text" name="name" class="form-control" id="name" maxlength="191" value="{{ old('name', $campaign->name) }}" required>
    </div>
</div>

@if (! $campaign->exists && ! config('adnetwork.paid_ads'))
<input type="hidden" name="format" value="rewarded">
<input type="hidden" name="funding" value="credits">
<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Campaign</strong></span>
    <div class="col-sm-9">
        <p class="form-control-static">Rewarded video or image in games, paid with exchange credits:
            {{ \App\Services\ExchangeCredits::format(app(\App\Services\ExchangeCredits::class)->pricePerViewMicros()) }} credit per completed view in other members' games, free in your own.</p>
    </div>
</div>
@endif

@if (! $campaign->exists && config('adnetwork.paid_ads'))
<div class="form-group">
    <label for="format" class="col-sm-3 control-label">Ad Format</label>
    <div class="col-sm-9">
        <select name="format" id="format" class="form-control">
            <option value="banner" @selected(old('format', 'banner') === 'banner')>Banner (pay per click)</option>
            <option value="rewarded" @selected(old('format') === 'rewarded')>Rewarded video / image in games (pay per 1,000 completed views)</option>
        </select>
        <p class="help-block">Rewarded ads play full screen when a player chooses to watch one for an in-game reward.</p>
    </div>
</div>

<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Pay with</strong></span>
    <div class="col-sm-9">
        <label class="radio-inline"><input type="radio" name="funding" value="cash" @checked($funding === 'cash')> Money (USD)</label>
        <label class="radio-inline"><input type="radio" name="funding" value="credits" @checked($funding === 'credits')> Exchange credits</label>
        <div data-show-when="funding=credits">
            <p class="help-block">
                Ad exchange, for rewarded campaigns: each completed view on another member's game costs
                {{ \App\Services\ExchangeCredits::format(app(\App\Services\ExchangeCredits::class)->pricePerViewMicros()) }} credit.
                Earn credits by showing exchange ads in your own games. On your own apps your campaign runs free,
                so it cross-promotes your games even with no credits.
            </p>
        </div>
    </div>
</div>
@endif

@if (! $campaign->exists && ! config('adnetwork.paid_ads'))
{{-- An exchange campaign: no bid or budget (described above). --}}
@elseif ($campaign->exists && $campaign->usesCredits())
<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Pay with</strong></span>
    <div class="col-sm-9"><p class="form-control-static">Exchange credits ({{ \App\Services\ExchangeCredits::format(app(\App\Services\ExchangeCredits::class)->pricePerViewMicros()) }} per completed view on other members' games; free on your own)</p></div>
</div>
@else
{{-- New campaigns choose how they pay; an existing cash campaign has no radio to watch. --}}
<div @unless ($campaign->exists) data-show-when="funding=cash" @endunless>
<div class="form-group">
    <label for="bid_amount" class="col-sm-3 control-label">Bid (USD) @if ($campaign->exists) per {{ $campaign->isRewarded() ? '1,000 completed views' : 'click' }} @else <small>per click; rewarded: per 1,000 completed views</small> @endif</label>
    <div class="col-sm-9">
        <input type="number" step="0.01" min="0.01" max="1000" name="bid_amount" class="form-control" id="bid_amount"
               value="{{ old('bid_amount', \App\Support\Money::plain($campaign->bid_amount)) }}">
    </div>
</div>

<div class="form-group">
    <label for="budget_amount" class="col-sm-3 control-label">Daily Budget (USD)</label>
    <div class="col-sm-9">
        <input type="number" step="0.01" min="1" max="1000000" name="budget_amount" class="form-control" id="budget_amount"
               value="{{ old('budget_amount', \App\Support\Money::plain($campaign->budget_amount)) }}">
    </div>
</div>
</div>
@endif

<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Start Date</strong></span>
    <div class="col-sm-9">
        <label class="radio-inline"><input type="radio" name="start_mode" value="immediately" @checked($startMode === 'immediately')> Immediately</label>
        <label class="radio-inline"><input type="radio" name="start_mode" value="specific" @checked($startMode === 'specific')> Specific date</label>
        <div data-show-when="start_mode=specific">
            <input type="date" name="start_date" class="form-control" value="{{ old('start_date', $campaign->start_date?->toDateString()) }}">
        </div>
    </div>
</div>

<div class="form-group">
    <span class="col-sm-3 control-label"><strong>End Date</strong></span>
    <div class="col-sm-9">
        <label class="radio-inline"><input type="radio" name="end_mode" value="never" @checked($endMode === 'never')> Never ends</label>
        <label class="radio-inline"><input type="radio" name="end_mode" value="specific" @checked($endMode === 'specific')> Specific date</label>
        <div data-show-when="end_mode=specific">
            <input type="date" name="end_date" class="form-control" value="{{ old('end_date', $campaign->end_date?->toDateString()) }}">
        </div>
    </div>
</div>

<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Country Targeting</strong></span>
    <div class="col-sm-9">
        <label class="radio-inline"><input type="radio" name="country_mode" value="all" @checked($countryMode === 'all')> All countries</label>
        <label class="radio-inline"><input type="radio" name="country_mode" value="include" @checked($countryMode === 'include')> Only these countries</label>
        <div data-show-when="country_mode=include">
            <select name="countries[]" class="form-control" multiple size="10" aria-label="Countries">
                @foreach (\App\Support\Countries::all() as $code => $countryName)
                    <option value="{{ $code }}" @selected(in_array($code, $selectedCountries, true))>{{ $countryName }}</option>
                @endforeach
            </select>
            <p class="help-block">Hold Ctrl / Cmd to select several countries.</p>
        </div>
    </div>
</div>

<div class="form-group">
    <span class="col-sm-3 control-label"><strong>Device Targeting</strong></span>
    <div class="col-sm-9">
        <label class="radio-inline"><input type="radio" name="device_mode" value="all" @checked($deviceMode === 'all')> All devices</label>
        <label class="radio-inline"><input type="radio" name="device_mode" value="specific" @checked($deviceMode === 'specific')> Specific devices</label>

        <div data-show-when="device_mode=specific">
            @foreach (['desktop' => 'Desktop', 'mobile' => 'Mobile', 'tablet' => 'Tablet'] as $value => $label)
                <label class="checkbox-inline"><input type="checkbox" name="devices[]" value="{{ $value }}" @checked(in_array($value, $devices, true))> {{ $label }}</label>
            @endforeach

            <div>
                <label class="radio-inline"><input type="radio" name="os_mode" value="all" @checked($osMode === 'all')> All operating systems</label>
                <label class="radio-inline"><input type="radio" name="os_mode" value="specific" @checked($osMode === 'specific')> Specific operating systems</label>
            </div>
            <div data-show-when="os_mode=specific">
                <label class="checkbox-inline"><input type="checkbox" name="operating_systems[]" value="android" @checked(in_array('android', $operatingSystems, true))> Android</label>
                <label class="checkbox-inline"><input type="checkbox" name="operating_systems[]" value="ios" @checked(in_array('ios', $operatingSystems, true))> iOS</label>
                <label class="checkbox-inline"><input type="checkbox" name="operating_systems[]" value="macos" @checked(in_array('macos', $operatingSystems, true))> Mac</label>
                <label class="checkbox-inline"><input type="checkbox" name="operating_systems[]" value="windows" @checked(in_array('windows', $operatingSystems, true))> Windows</label>
                <p class="help-block">Linux and unknown desktops see every desktop campaign.</p>
            </div>
        </div>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-offset-3 col-sm-9">
        <button type="submit" class="btn btn-info">{{ $buttonText ?? 'Save' }}</button>
    </div>
</div>
