@csrf

<div class="form-group">
    <span class="col-sm-2 control-label"><strong>Campaign</strong></span>
    <div class="col-sm-10"><p class="form-control-static">{{ $campaign->name }}</p></div>
</div>

<div class="form-group">
    <label for="url" class="col-sm-2 control-label">URL</label>
    <div class="col-sm-10">
        <input type="url" name="url" class="form-control" id="url" placeholder="https://example.com/" maxlength="500"
               value="{{ old('url', $ad->url) }}" required>
    </div>
</div>

<div class="form-group">
    <label for="headline" class="col-sm-2 control-label">Headline</label>
    <div class="col-sm-10">
        <input type="text" name="headline" class="form-control" id="headline" minlength="3" maxlength="100"
               value="{{ old('headline', $ad->headline) }}" required>
    </div>
</div>

<div class="form-group">
    <label for="brand_name" class="col-sm-2 control-label">Brand Name</label>
    <div class="col-sm-10">
        <input type="text" name="brand_name" class="form-control" id="brand_name" minlength="2" maxlength="100"
               value="{{ old('brand_name', $ad->brand_name) }}" required>
    </div>
</div>

<div class="form-group">
    <label for="image" class="col-sm-2 control-label">{{ $campaign->isRewarded() ? 'Icon (optional)' : 'Image' }}</label>
    <div class="col-sm-10">
        <input type="file" name="image" class="form-control" id="image" accept="image/png,image/jpeg,image/gif,image/webp" @required(! $ad->exists && ! $campaign->isRewarded())>
        <p class="help-block">PNG, JPEG, GIF or WebP, up to {{ config('adnetwork.max_image_kb') }} KB.@if ($ad->exists) Leave empty to keep the current image.@endif</p>
    </div>
</div>

@if ($campaign->isRewarded())
<div class="form-group">
    <label for="media" class="col-sm-2 control-label">Video or image</label>
    <div class="col-sm-10">
        <input type="file" name="media" class="form-control" id="media" accept="video/mp4,video/webm,video/quicktime,image/png,image/jpeg,image/webp" @required(! $ad->media_path)>
        <p class="help-block">Shown full screen in games. MP4 (H.264) 1280&times;720 or 1920&times;1080 plays everywhere; up to {{ intdiv(config('adnetwork.max_media_kb', 102400), 1024) }} MB.@if ($ad->media_path) Leave empty to keep the current file.@endif</p>
    </div>
</div>
<div class="form-group">
    <label for="duration_seconds" class="col-sm-2 control-label">Length (s)</label>
    <div class="col-sm-4">
        <input type="number" name="duration_seconds" id="duration_seconds" class="form-control" min="5" max="120" value="{{ old('duration_seconds', $ad->duration_seconds ?? 30) }}" required>
    </div>
    <label for="min_view_seconds" class="col-sm-2 control-label">Billable after (s)</label>
    <div class="col-sm-4">
        <input type="number" name="min_view_seconds" id="min_view_seconds" class="form-control" min="0" max="120" value="{{ old('min_view_seconds', $ad->min_view_seconds ?? 15) }}" required>
        <p class="help-block">You pay, and the player is rewarded, once this much has been watched.</p>
    </div>
</div>
<div class="form-group">
    <label for="body" class="col-sm-2 control-label">Text</label>
    <div class="col-sm-10"><input type="text" name="body" id="body" class="form-control" maxlength="200" value="{{ old('body', $ad->body) }}"></div>
</div>
<div class="form-group">
    <label for="cta" class="col-sm-2 control-label">Button</label>
    <div class="col-sm-10"><input type="text" name="cta" id="cta" class="form-control" maxlength="25" value="{{ old('cta', $ad->cta) }}" placeholder="Play free"></div>
</div>
<div class="form-group">
    <span class="col-sm-2 control-label"><strong>Store links</strong></span>
    <div class="col-sm-10"><p class="help-block">Optional. Players on each platform go to its link when they tap the ad; leave one empty to use the URL above.</p></div>
</div>
@foreach (['url_ios' => ['iPhone / iPad', 'https://apps.apple.com/app/id…'], 'url_android' => ['Android', 'https://play.google.com/store/apps/details?id=…'], 'url_macos' => ['Mac', 'https://apps.apple.com/app/id…'], 'url_windows' => ['Windows', 'https://apps.microsoft.com/detail/…']] as $field => [$label, $placeholder])
<div class="form-group">
    <label for="{{ $field }}" class="col-sm-2 control-label">{{ $label }}</label>
    <div class="col-sm-10"><input type="url" name="{{ $field }}" id="{{ $field }}" class="form-control" maxlength="500" value="{{ old($field, $ad->$field) }}" placeholder="{{ $placeholder }}"></div>
</div>
@endforeach
@endif

<div class="form-group">
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="btn btn-info">{{ $buttonText ?? 'Save' }}</button>
    </div>
</div>
