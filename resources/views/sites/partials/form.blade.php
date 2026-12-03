@csrf

<div class="form-group">
    <label for="name" class="col-sm-2 control-label">Site Name</label>
    <div class="col-sm-10">
        <input type="text" name="name" class="form-control" id="name" minlength="3" maxlength="191" value="{{ old('name', $site->name) }}" required>
    </div>
</div>

<div class="form-group">
    <label for="url" class="col-sm-2 control-label">URL</label>
    <div class="col-sm-10">
        <input type="url" name="url" class="form-control" id="url" placeholder="https://example.com" maxlength="191" value="{{ old('url', $site->url) }}" required>
        @if ($site->exists)
            <p class="help-block">Changing the URL or platform sends the site back for approval.</p>
        @endif
    </div>
</div>

<div class="form-group">
    <label for="platform" class="col-sm-2 control-label">Platform</label>
    <div class="col-sm-10">
        <select name="platform" id="platform" class="form-control">
            @foreach (\App\Models\Site::PLATFORMS as $value => $label)
                <option value="{{ $value }}" @selected(old('platform', $site->platform) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="form-group">
    <label for="exchange_mode" class="col-sm-2 control-label">Ad exchange</label>
    <div class="col-sm-10">
        <select name="exchange_mode" id="exchange_mode" class="form-control">
            @foreach (\App\Models\Site::EXCHANGE_MODES as $value => $label)
                <option value="{{ $value }}" @selected(old('exchange_mode', $site->exchange_mode ?? \App\Models\Site::EXCHANGE_BACKFILL) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <p class="help-block">For rewarded ad units. Each completed exchange view of another member's ad earns you
            {{ \App\Services\ExchangeCredits::format(app(\App\Services\ExchangeCredits::class)->earnedPerViewMicros()) }} credit, which you spend to promote your own games.
            Your own exchange campaigns always run free on your apps unless this is off.</p>
    </div>
</div>

<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="btn btn-info">{{ $buttonText ?? 'Save' }}</button>
    </div>
</div>
