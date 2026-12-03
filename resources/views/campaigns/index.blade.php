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
                    <th>ID</th>
                    <th>Name</th>
                    <th>Edit</th>
                    <th>Start Date</th>
                    <th>End Date</th>
                    <th>Enabled</th>
                    <th>Status</th>
                    <th>Bid Amount</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>CTR</th>
                    <th>Cost</th>
                    <th>Daily Budget</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($campaigns as $c)
                    @php
                        $impressions = (int) ($stats[$c->id]->impressions ?? 0);
                        $clicks = (int) ($stats[$c->id]->clicks ?? 0);
                    @endphp
                    <tr>
                        <td>{{ $c->id }}</td>
                        <td><a href="{{ route('campaigns.show', $c) }}">{{ $c->name }}</a></td>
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
                        <td>$@money($c->bid_amount)</td>
                        <td>{{ $impressions }}</td>
                        <td>{{ $clicks }}</td>
                        <td>{{ $impressions > 0 ? number_format($clicks / $impressions * 100, 2) : '0' }}%</td>
                        <td>$@money($costs[$c->id] ?? 0)</td>
                        <td>$@money($c->budget_amount)</td>
                    </tr>
                @empty
                    <tr><td colspan="13">No campaigns yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
