@csrf

<div class="form-group">
    <span class="col-sm-2 control-label"><strong>Site</strong></span>
    <div class="col-sm-10"><p class="form-control-static">{{ $site->name }}</p></div>
</div>

<div class="form-group">
    <label for="name" class="col-sm-2 control-label">Widget Name</label>
    <div class="col-sm-10">
        <input type="text" name="name" class="form-control" id="name" minlength="3" maxlength="191" value="{{ old('name', $widget->name) }}" required>
    </div>
</div>

@php($rewardedUnit = $widget->exists ? $widget->isRewarded() : old('format') === 'rewarded')
@unless ($widget->exists)
<div class="form-group">
    <label for="format" class="col-sm-2 control-label">Format</label>
    <div class="col-sm-10">
        <select name="format" id="format" class="form-control">
            <option value="banner" @selected(old('format', 'banner') === 'banner')>Banner</option>
            <option value="rewarded" @selected(old('format') === 'rewarded')>Rewarded (games: watch an ad for a reward)</option>
        </select>
        <p class="help-block">The reward settings below apply to rewarded units only.</p>
    </div>
</div>
@endunless
@if (! $widget->exists || $widget->isRewarded())
<div class="form-group">
    <label for="reward_amount" class="col-sm-2 control-label">Reward</label>
    <div class="col-sm-3">
        <input type="number" name="reward_amount" id="reward_amount" class="form-control" min="1" value="{{ old('reward_amount', $widget->reward_amount ?? 50) }}">
    </div>
    <div class="col-sm-3">
        <input type="text" name="reward_type" id="reward_type" class="form-control" maxlength="40" aria-label="Reward type" value="{{ old('reward_type', $widget->reward_type ?? 'coins') }}">
    </div>
    <label for="rewards_per_device_per_day" class="col-sm-2 control-label">Daily cap</label>
    <div class="col-sm-2">
        <input type="number" name="rewards_per_device_per_day" id="rewards_per_device_per_day" class="form-control" min="1" max="500" value="{{ old('rewards_per_device_per_day', $widget->rewards_per_device_per_day ?? 20) }}">
    </div>
</div>
<div class="form-group">
    <label for="callback_url" class="col-sm-2 control-label">Reward callback</label>
    <div class="col-sm-10">
        <input type="url" name="callback_url" id="callback_url" class="form-control" maxlength="2048" placeholder="https://api.mygame.com/rewards (optional)" value="{{ old('callback_url', $widget->callback_url) }}">
        <p class="help-block">Optional. Your game server is called with an HMAC-signed request after every rewarded view.</p>
    </div>
</div>
@endif

<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="btn btn-info">{{ $buttonText ?? 'Save' }}</button>
    </div>
</div>
