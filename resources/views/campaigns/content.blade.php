@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading">
        <h2>Create and View Ads For Campaign "{{ $campaign->name }}"</h2>
        <a href="{{ route('ads.create', ['cid' => $campaign->id]) }}" class="btn btn-primary">Create Ad</a>
    </div>

    <div class="panel-body">
        @include('campaigns.partials.tabs')

        <div class="clearfix" style="margin-top: 15px">
            <h4 class="pull-left">Ads</h4>
            @include('partials.date-range')
        </div>

        <div class="table-responsive">
            <table class="table table-striped table-bordered table-hover">
                <thead>
                <tr>
                    <th>Ad ID</th>
                    <th>Status</th>
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>CTR</th>
                    <th>Avg. CPC</th>
                    <th>Cost</th>
                    <th>Added On</th>
                    <th>Ad Enabled</th>
                    <th>Campaign Enabled</th>
                    <th>Edit</th>
                    <th>Ad Preview</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($ads as $ad)
                    @php
                        $impressions = (int) ($stats[$ad->id]->impressions ?? 0);
                        $clicks = (int) ($stats[$ad->id]->clicks ?? 0);
                        $cost = (int) ($costs[$ad->id] ?? 0);
                    @endphp
                    <tr>
                        <td>{{ $ad->id }}</td>
                        <td>{{ $ad->status }}</td>
                        <td>{{ $impressions }}</td>
                        <td>{{ $clicks }}</td>
                        <td>{{ $impressions > 0 ? number_format($clicks / $impressions * 100, 2) : '0' }}%</td>
                        <td>$@money($clicks > 0 ? $cost / $clicks : 0)</td>
                        <td>$@money($cost)</td>
                        <td>{{ $ad->created_at }}</td>
                        <td>
                            <label class="switch">
                                <input type="checkbox" aria-label="Enable ad"
                                       data-toggle-url-on="{{ route('ads.enable', $ad) }}"
                                       data-toggle-url-off="{{ route('ads.disable', $ad) }}"
                                       @checked($ad->enabled)>
                                <span class="slider"></span>
                            </label>
                        </td>
                        <td>{{ $campaign->enabled ? 'Yes' : 'No' }}</td>
                        <td class="table-actions">
                            <a href="{{ route('ads.edit', $ad) }}">Edit</a>
                            <form method="POST" action="{{ route('ads.destroy', $ad) }}" data-confirm="Delete this ad?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-link btn-xs">Delete</button>
                            </form>
                        </td>
                        <td>@include('ads.partials.preview', ['ad' => $ad])</td>
                    </tr>
                @empty
                    <tr><td colspan="12">No ads yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
