@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-6 col-md-offset-3">
            <div class="panel panel-default" style="margin-top: 20px">
                <div class="panel-heading"><h3 style="margin: 6px 0">Connect {{ $client_name }}</h3></div>
                <div class="panel-body">
                    <p><strong>{{ $client_name }}</strong> at <code>{{ $redirectHost }}</code> wants to connect to your
                        {{ config('app.name') }} publisher account (<strong>{{ $user->email }}</strong>).</p>
                    <p>It will be able to:</p>
                    <ul>
                        <li>add apps and sites, and create ad units (rewarded and banner) for them;</li>
                        <li>request rewarded ads for your units on behalf of your players;</li>
                        <li>read your units and earnings reports.</li>
                    </ul>
                    <p class="text-muted">It cannot see or change your advertiser campaigns, balance or password.
                        You can disconnect it at any time on your <a href="{{ route('account') }}">Account</a> page.</p>

                    <form method="POST" action="{{ route('connect.approve') }}" style="display: inline">
                        @csrf
                        @foreach (['client_name', 'redirect_uri', 'state', 'code_challenge'] as $field)
                            <input type="hidden" name="{{ $field }}" value="{{ $$field }}">
                        @endforeach
                        <input type="hidden" name="code_challenge_method" value="S256">
                        <button type="submit" name="decision" value="approve" class="btn btn-primary">Connect</button>
                        <button type="submit" name="decision" value="deny" class="btn btn-default">Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
