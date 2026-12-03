@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-body">
        <p><a href="{{ route('sites.create') }}" class="btn btn-primary">Add Site or App</a></p>

        <div class="clearfix">
            <h4 class="pull-left">Sites / Apps</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr>
                    <th>Name</th>
                    <th>ID</th>
                    <th>Edit</th>
                    <th>Status</th>
                    <th>Platform</th>
                    <th>URL</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>CTR</th>
                    <th>Revenue</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($sites as $site)
                    @php
                        $impressions = (int) ($stats[$site->id]->impressions ?? 0);
                        $clicks = (int) ($stats[$site->id]->clicks ?? 0);
                    @endphp
                    <tr>
                        <td><a href="{{ route('sites.show', $site) }}">{{ $site->name }}</a></td>
                        <td><code>{{ $site->id }}</code></td>
                        <td><a href="{{ route('sites.settings', $site) }}">Edit</a></td>
                        <td>{{ $site->approval_status }}</td>
                        <td>{{ \App\Models\Site::PLATFORMS[$site->platform] ?? $site->platform }}</td>
                        <td>{{ $site->url }}</td>
                        <td>{{ $impressions }}</td>
                        <td>{{ $clicks }}</td>
                        <td>{{ $impressions > 0 ? number_format($clicks / $impressions * 100, 3) : '0' }}%</td>
                        <td>$@money($accounting->publisherShareOf($stats[$site->id]->total_cost ?? 0))</td>
                    </tr>
                @empty
                    <tr><td colspan="10">No sites yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
