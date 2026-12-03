@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Campaign "{{ $campaign->name }}" Performance</h2>
        <a href="{{ route('ads.create', ['cid' => $campaign->id]) }}" class="btn btn-primary">Create Ad</a>
    </div>

    <div class="panel-body">
        @include('campaigns.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">"{{ $campaign->name }}"</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr><th>Date</th><th>Impressions</th><th>Clicks</th><th>Cost</th></tr>
                </thead>
                <tbody>
                @forelse ($reports as $report)
                    <tr>
                        <td>{{ $report->report_date }}</td>
                        <td>{{ (int) $report->impressions }}</td>
                        <td>{{ (int) $report->clicks }}</td>
                        <td>$@money($costs[$report->report_date] ?? 0)</td>
                    </tr>
                @empty
                    <tr><td colspan="4">No activity in this date range.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
