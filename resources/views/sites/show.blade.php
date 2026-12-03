@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Site "{{ $site->name }}" Performance</h2>
        <a href="{{ route('widgets.create', ['sid' => $site->id]) }}" class="btn btn-primary">Create Ad Unit</a>
    </div>

    <div class="panel-body">
        @include('sites.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">Banner ads, daily</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr><th>Date</th><th>Impressions</th><th>Clicks</th><th>Revenue</th></tr>
                </thead>
                <tbody>
                @forelse ($reports as $report)
                    <tr>
                        <td>{{ $report->report_date }}</td>
                        <td>{{ (int) $report->impressions }}</td>
                        <td>{{ (int) $report->clicks }}</td>
                        <td>$@money($accounting->publisherShareOf($report->total_cost))</td>
                    </tr>
                @empty
                    <tr><td colspan="4">No activity in this date range.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($rewarded !== null)
            <h4 style="margin-top: 25px">Rewarded ads, daily (UTC)</h4>
            <div class="table-responsive">
                <table class="table table-striped table-bordered table-hover">
                    <thead><tr><th>Date</th><th>Requests</th><th>Fill</th><th>Completed views</th><th>Clicks</th><th>Earnings</th><th>eCPM</th></tr></thead>
                    <tbody>
                    @forelse ($rewarded as $day)
                        <tr>
                            <td>{{ $day->report_date }}</td>
                            <td>{{ number_format((int) $day->requests) }}</td>
                            <td>{{ $day->requests > 0 ? round(100 * $day->fills / $day->requests).'%' : '–' }}</td>
                            <td>{{ number_format((int) $day->completions) }}</td>
                            <td>{{ number_format((int) $day->clicks) }}</td>
                            <td>${{ number_format($day->earnings_micros / 1_000_000, 2) }}</td>
                            <td>{{ $day->completions > 0 ? '$'.number_format($day->earnings_micros / $day->completions / 1000, 2) : '–' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No rewarded activity in this date range.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
