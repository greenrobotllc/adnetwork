@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Site "{{ $site->name }}" Content</h2>
        <a href="{{ route('widgets.create', ['sid' => $site->id]) }}" class="btn btn-primary">Create Widget</a>
    </div>

    <div class="panel-body">
        @include('sites.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">Widgets</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr><th>ID</th><th>Name</th><th>Site/App</th><th>Impressions</th><th>Clicks</th></tr>
                </thead>
                <tbody>
                @forelse ($widgets as $widget)
                    <tr>
                        <td>{{ $widget->id }}</td>
                        <td><a href="{{ route('widgets.show', $widget) }}">{{ $widget->name }}</a></td>
                        <td>{{ $site->name }}</td>
                        <td>{{ (int) ($stats[$widget->id]->impressions ?? 0) }}</td>
                        <td>{{ (int) ($stats[$widget->id]->clicks ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No widgets yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
