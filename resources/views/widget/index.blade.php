@extends('layouts.app')

@section('content')
<div class="container">
    <h2>Ad Units</h2>
    <div class="table-responsive">
        <table class="table">
            <thead>
            <tr><th>ID</th><th>Name</th><th>Site/App</th></tr>
            </thead>
            <tbody>
            @forelse ($widgets as $widget)
                <tr>
                    <td>{{ $widget->id }}</td>
                    <td><a href="{{ route('widgets.show', $widget) }}">{{ $widget->name }}</a></td>
                    <td>{{ $widget->site?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No ad units yet. Create one from a site's Content tab.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
