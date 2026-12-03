@extends('layouts.app')

@section('content')
<div class="container">
    @foreach (['Pending Ads' => $pending_ads, 'Approved Ads' => $approved_ads, 'Denied Ads' => $denied_ads] as $title => $ads)
        <h4>{{ $title }} ({{ $ads->count() }})</h4>
        @forelse ($ads as $ad)
            <div style="padding: 10px">
                @include('ads.partials.preview', ['ad' => $ad])
                <p class="text-muted">Destination: {{ $ad->url }}</p>
                <div class="table-actions">
                    @if ($ad->status !== \App\Models\Ad::STATUS_APPROVED)
                        <form method="POST" action="{{ route('admin.ads.approve', $ad) }}">@csrf<button type="submit" class="btn btn-success btn-xs">Approve</button></form>
                    @endif
                    @if ($ad->status !== \App\Models\Ad::STATUS_DENIED)
                        <form method="POST" action="{{ route('admin.ads.deny', $ad) }}">@csrf<button type="submit" class="btn btn-danger btn-xs">Deny</button></form>
                    @endif
                    @if ($ad->status !== \App\Models\Ad::STATUS_PENDING)
                        <form method="POST" action="{{ route('admin.ads.reset', $ad) }}">@csrf<button type="submit" class="btn btn-default btn-xs">Reset</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p>None.</p>
        @endforelse
    @endforeach

    <hr>

    @foreach (['Pending Sites' => $pending_sites, 'Approved Sites' => $approved_sites, 'Denied Sites' => $denied_sites] as $title => $sites)
        <h4>{{ $title }} ({{ $sites->count() }})</h4>
        @forelse ($sites as $site)
            <div style="padding: 10px">
                <strong>{{ $site->name }}</strong> ({{ $site->platform }}) &ndash; {{ $site->url }}
                <div class="table-actions">
                    @if ($site->approval_status !== \App\Models\Site::STATUS_APPROVED)
                        <form method="POST" action="{{ route('admin.sites.approve', $site) }}">@csrf<button type="submit" class="btn btn-success btn-xs">Approve</button></form>
                    @endif
                    @if ($site->approval_status !== \App\Models\Site::STATUS_DENIED)
                        <form method="POST" action="{{ route('admin.sites.deny', $site) }}">@csrf<button type="submit" class="btn btn-danger btn-xs">Deny</button></form>
                    @endif
                    @if ($site->approval_status !== \App\Models\Site::STATUS_PENDING)
                        <form method="POST" action="{{ route('admin.sites.reset', $site) }}">@csrf<button type="submit" class="btn btn-default btn-xs">Reset</button></form>
                    @endif
                </div>
            </div>
        @empty
            <p>None.</p>
        @endforelse
    @endforeach
</div>
@endsection
