@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-body">
        <p><a href="{{ route('campaigns.create') }}" class="btn btn-primary">Create Campaign</a></p>

        <div class="clearfix">
            <h4 class="pull-left">Campaigns</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr>
                    <th>Name</th>
                    <th>Format</th>
                    <th>Edit</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Enabled</th>
                    <th>Status</th>
                    <th>Bid</th>
                    <th>Impressions / Fills</th>
                    <th>Clicks / Completed</th>
                    <th>CTR / Completion</th>
                    <th>Cost</th>
                    <th>Daily Budget</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($campaigns as $c)
                    @php
                        $r = $rewarded[$c->id] ?? null;
                        $impressions = $c->isRewarded() ? (int) ($r->fills ?? 0) : (int) ($stats[$c->id]->impressions ?? 0);
                        $clicks = $c->isRewarded() ? (int) ($r->completions ?? 0) : (int) ($stats[$c->id]->clicks ?? 0);
                    @endphp
                    <tr>
                        <td><a href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a></td>
                        <td><span class="label {{ $c->isRewarded() ? 'label-success' : 'label-default' }} unit-format">{{ $c->isRewarded() ? 'Rewarded' : 'Banner' }}</span>@if ($c->usesCredits()) <span class="label label-info unit-format">Exchange</span>@endif</td>
                        <td><a href="{{ route('campaigns.settings', $c) }}">Edit</a></td>
                        <td>{{ $c->start_date?->toDateString() }}</td>
                        <td>{{ $c->end_date?->toDateString() ?? 'N/A' }}</td>
                        <td>
                            <span id="campaign-state-{{ $c->id }}">{{ $c->enabled ? 'On' : 'Off' }}</span>
                            <label class="switch">
                                <input type="checkbox" aria-label="Enable campaign"
                                       data-toggle-url-on="{{ route('campaigns.enable', $c) }}"
                                       data-toggle-url-off="{{ route('campaigns.disable', $c) }}"
                                       data-toggle-label="#campaign-state-{{ $c->id }}"
                                       @checked($c->enabled)>
                                <span class="slider"></span>
                            </label>
                        </td>
                        <td>{{ $c->status }}</td>
                        <td>@if ($c->usesCredits()) {{ \App\Services\ExchangeCredits::format(app(\App\Services\ExchangeCredits::class)->pricePerViewMicros()) }} <small class="text-muted">credit / view</small> @elseif ($c->isRewarded()) ${{ number_format($c->bid_cpm_micros / 1_000_000, 2) }} <small class="text-muted">CPM</small> @else $@money($c->bid_amount) <small class="text-muted">CPC</small> @endif</td>
                        <td>{{ number_format($impressions) }}</td>
                        <td>{{ number_format($clicks) }}</td>
                        <td>{{ $impressions > 0 ? number_format($clicks / $impressions * 100, 2) : '0' }}%</td>
                        <td>@if ($c->usesCredits()) {{ \App\Services\ExchangeCredits::format($r->credits_spent_micros ?? 0) }} <small class="text-muted">credits</small> @elseif ($c->isRewarded()) ${{ number_format(((int) ($r->cost_micros ?? 0)) / 1_000_000, 2) }} @else $@money($costs[$c->id] ?? 0) @endif</td>
                        <td>@if ($c->usesCredits()) <span class="text-muted">n/a</span> @else $@money($c->budget_amount) @endif</td>
                    </tr>
                @empty
                    <tr><td colspan="13">No campaigns yet. <a href="{{ route('campaigns.create') }}">Create one</a>.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
