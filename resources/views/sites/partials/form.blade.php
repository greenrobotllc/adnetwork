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
    <div class="col-sm-offset-2 col-sm-10">
        <button type="submit" class="btn btn-info">{{ $buttonText ?? 'Save' }}</button>
    </div>
</div>
