@extends('layouts.app')

@section('content')
<div class="container">
    @include('campaigns.partials.tabs')

    <div class="panel-heading">
        <h2>Campaign "{{ $campaign->name }}" Whitelist Target Only Targeting</h2>
    </div>
    <div class="panel-body">
        @include('campaigns.partials.targeting-mode', ['mode' => 'targetonly'])

        <h4>Target New Publisher Sites/Apps</h4>
        <form action="{{ route('targetonly.store') }}" method="POST">
            @csrf
            <input type="hidden" name="campaign_id" value="{{ $campaign->id }}">
            <div class="form-group">
                <label for="site_id">Site ID:</label>
                <input type="text" class="form-control" name="site_id" id="site_id" required>
            </div>
            <button type="submit" class="btn btn-default">Submit</button>
        </form>

        <hr>
        <h4>Target Publisher Sites/Apps</h4>
        <table class="table">
            @forelse ($targetonly as $entry)
                <tr>
                    <td>{{ $entry->site_id }}</td>
                    <td>
                        <form method="POST" action="{{ route('targetonly.destroy', $entry) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td>No sites targeted yet: this campaign will not run anywhere.</td></tr>
            @endforelse
        </table>
    </div>
</div>
@endsection
