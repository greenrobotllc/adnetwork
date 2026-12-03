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

    <hr>

    <h4 id="credits">Exchange credits</h4>
    <p class="text-muted">Grant credits (for example to seed your own games or a new partner), or enter a negative amount to revoke. A revocation never takes a balance below zero.</p>
    <div class="table-responsive">
        <table class="table table-condensed">
            <thead><tr><th>Member</th><th>Credits</th><th>Grant / revoke</th></tr></thead>
            <tbody>
            @foreach ($members as $member)
                <tr>
                    <td>{{ $member->name }} <small class="text-muted">{{ $member->email }}</small></td>
                    <td>{{ \App\Services\ExchangeCredits::format($member->exchange_credit_micros) }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.users.credits', $member) }}" class="form-inline">
                            @csrf
                            <input type="number" name="credits" step="0.01" min="-1000000" max="1000000" class="form-control input-sm" style="width: 110px" aria-label="Credits for {{ $member->name }}" required>
                            <input type="text" name="note" maxlength="191" class="form-control input-sm" placeholder="Note (optional)" aria-label="Note">
                            <button type="submit" class="btn btn-default btn-sm">Apply</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    @if ($adjustments->isNotEmpty())
        <h5>Recent adjustments</h5>
        <table class="table table-condensed">
            <thead><tr><th>Date</th><th>Member</th><th>Credits</th><th>Reason</th><th>By</th></tr></thead>
            <tbody>
            @foreach ($adjustments as $a)
                <tr>
                    <td>{{ $a->created_at->toDateTimeString() }}</td>
                    <td>{{ $a->user?->name }}</td>
                    <td>{{ $a->amount_micros > 0 ? '+' : '' }}{{ \App\Services\ExchangeCredits::format($a->amount_micros) }}</td>
                    <td>{{ ucfirst($a->reason) }}{{ $a->note ? ': '.$a->note : '' }}</td>
                    <td>{{ $a->admin?->name ?? 'system' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
