@extends('layouts.app')

@section('content')
<div class="container">
    @include('campaigns.partials.tabs')

    <div class="panel-heading">
        <h2>Campaign "{{ $campaign->name }}" Block Blacklist Targeting</h2>
    </div>
    <div class="panel-body">
        @include('campaigns.partials.targeting-mode', ['mode' => 'blacklist'])

        <h4>Block New Publisher Sites/Apps</h4>
        <form action="{{ route('campaign_blocks.store') }}" method="POST">
            @csrf
            <input type="hidden" name="campaign_id" value="{{ $campaign->id }}">
            <div class="form-group">
                <label for="site_id">Site ID:</label>
                <input type="text" class="form-control" name="site_id" id="site_id" required>
            </div>
            <button type="submit" class="btn btn-default">Submit</button>
        </form>

        <hr>
        <h4>Blocked Publisher Sites/Apps</h4>
        <table class="table">
            @forelse ($blocks as $block)
                <tr>
                    <td>{{ $block->site_id }}</td>
                    <td>
                        <form method="POST" action="{{ route('campaign_blocks.destroy', $block) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td>No blocked sites.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
