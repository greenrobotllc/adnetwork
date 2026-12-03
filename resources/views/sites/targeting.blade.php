@extends('layouts.app')

@section('content')
<div class="container">
    @include('sites.partials.tabs')

    <div class="panel-heading"><h2>Site "{{ $site->name }}" Targeting</h2></div>
    <div class="panel-body">
        <h4>Block New Advertiser Campaigns</h4>
        <form action="{{ route('blocks.store') }}" method="POST">
            @csrf
            <input type="hidden" name="site_id" value="{{ $site->id }}">
            <div class="form-group">
                <label for="campaign_id">Campaign ID:</label>
                <input type="text" class="form-control" name="campaign_id" id="campaign_id" required>
            </div>
            <button type="submit" class="btn btn-default">Submit</button>
        </form>

        <hr>
        <h4>Blocked Advertiser Campaigns</h4>
        <table class="table">
            @forelse ($blocks as $block)
                <tr>
                    <td>{{ $block->campaign_id }}</td>
                    <td>
                        <form method="POST" action="{{ route('blocks.destroy', $block) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td>No blocked campaigns.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
