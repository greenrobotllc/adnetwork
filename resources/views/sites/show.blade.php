@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Site "{{ $site->name }}" Performance</h2>
        <a href="{{ route('widgets.create', ['sid' => $site->id]) }}" class="btn btn-primary">Create Widget</a>
    </div>

    <div class="panel-body">
        @include('sites.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">Daily Reports</h4>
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
    </div>
</div>
@endsection
