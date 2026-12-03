{{-- Static preview of a creative for the advertiser / admin UI. --}}
<div class="ad-preview">
    @if ($ad->isRewarded() && $ad->mediaSrc())
        @if ($ad->media_kind === 'video')
            <video src="{{ $ad->mediaSrc() }}" controls muted preload="metadata" width="320"></video>
        @else
            <img src="{{ $ad->mediaSrc() }}" width="320" alt="">
        @endif
        <p><small>Rewarded &middot; {{ $ad->duration_seconds }}s, billable after {{ $ad->min_view_seconds }}s @if ($ad->cta) &middot; button "{{ $ad->cta }}" @endif</small></p>
    @endif
    <table>
        <tr>
            <td>
                <a href="{{ $ad->destinationUrl() ?? '#' }}" target="_blank" rel="noopener noreferrer nofollow">
                    @if ($ad->imageSrc())
                        <img src="{{ $ad->imageSrc() }}" width="80" height="80" alt="">
                    @endif
                </a>
            </td>
            <td>
                <a href="{{ $ad->destinationUrl() ?? '#' }}" target="_blank" rel="noopener noreferrer nofollow">{{ $ad->headline }}</a>
                <br><small>{{ $ad->brand_name }}</small>
            </td>
        </tr>
    </table>
</div>
