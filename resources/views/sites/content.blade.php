@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Site "{{ $site->name }}" Content</h2>
        <a href="{{ route('widgets.create', ['sid' => $site->id]) }}" class="btn btn-primary">Create Ad Unit</a>
    </div>

    <div class="panel-body">
        @include('sites.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">Ad Units</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr><th>Name</th><th>Format</th><th>Key / ID</th><th>Impressions</th><th>Clicks</th><th>Completed views</th><th>Rewarded earnings</th></tr>
                </thead>
                <tbody>
                @forelse ($widgets as $widget)
                    <tr>
                        <td><a href="{{ route('widgets.show', $widget) }}">{{ $widget->name }}</a></td>
                        <td><span class="label {{ $widget->isRewarded() ? 'label-success' : 'label-default' }} unit-format">{{ $widget->isRewarded() ? 'Rewarded' : 'Banner' }}</span></td>
                        <td><code>{{ $widget->isRewarded() ? $widget->public_key : $widget->id }}</code></td>
                        @if ($widget->isRewarded())
                            <td>–</td><td>–</td>
                            <td>{{ number_format((int) ($rewardedStats[$widget->id]->completions ?? 0)) }}</td>
                            <td>${{ number_format(((int) ($rewardedStats[$widget->id]->earnings_micros ?? 0)) / 1_000_000, 2) }}</td>
                        @else
                            <td>{{ (int) ($stats[$widget->id]->impressions ?? 0) }}</td>
                            <td>{{ (int) ($stats[$widget->id]->clicks ?? 0) }}</td>
                            <td>–</td><td>–</td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7">No ad units yet. <a href="{{ route('widgets.create', ['sid' => $site->id]) }}">Create one</a>: a banner for web pages, or rewarded for games.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
