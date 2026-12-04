@extends('layouts.app')

@section('content')
<div class="container">
    <div class="panel-heading"><h4>Account</h4></div>

    <div class="panel-body">
        @if (request('deposited') === 'yes')
            <div class="alert alert-info">Thanks! Your deposit will appear in your balance as soon as Stripe confirms the payment.</div>
        @endif

        @if (config('adnetwork.paid_ads'))
        <h4>Fund Advertiser Account</h4>
        <p>Minimum ${{ number_format($minDeposit, 2) }}, maximum ${{ number_format($maxDeposit, 2) }}. Payments are processed by Stripe Checkout.</p>

        <form class="form-inline" method="POST" action="{{ route('deposits.store') }}">
            @csrf
            <div class="form-group">
                <label for="amount">Amount (USD):</label>
                <input id="amount" type="number" class="form-control" name="amount" value="{{ old('amount') }}"
                       min="{{ $minDeposit }}" max="{{ $maxDeposit }}" step="0.01" required>
            </div>
            <button type="submit" class="btn btn-primary">Fund Account</button>
        </form>

        <hr>
        @endif

        <h4 id="exchange">Ad exchange credits</h4>
        <p>
            Balance: <strong>{{ \App\Services\ExchangeCredits::format($exchange['balance']) }} credits</strong>
            &nbsp;|&nbsp; Last 30 days: earned {{ \App\Services\ExchangeCredits::format($exchange['earned']) }},
            spent {{ \App\Services\ExchangeCredits::format($exchange['spent']) }}
        </p>
        <p class="help-block">
            Your games earn {{ \App\Services\ExchangeCredits::format($exchange['earn']) }} credit for each completed exchange view of another member's ad,
            in rewarded units of apps with the exchange on (see each app's settings). A completed view of your
            <a href="{{ route('campaigns.create') }}">exchange campaign</a> in another member's game costs
            {{ \App\Services\ExchangeCredits::format($exchange['price']) }} credit; in your own games it is free. Credits have no cash value.
        </p>
        @if ($exchange['adjustments']->isNotEmpty())
            <table class="table table-condensed">
                <thead><tr><th>Date</th><th>Credits</th><th>Reason</th></tr></thead>
                <tbody>
                @foreach ($exchange['adjustments'] as $a)
                    <tr>
                        <td>{{ $a->created_at->toDateString() }}</td>
                        <td>{{ $a->amount_micros > 0 ? '+' : '' }}{{ \App\Services\ExchangeCredits::format($a->amount_micros) }}</td>
                        <td>{{ ucfirst($a->reason) }}{{ $a->note ? ': '.$a->note : '' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif

        <hr>

        <h4>Connected apps</h4>
        <p>Adservers you connected with <em>Connect to Liberty</em>. Each has its own key; disconnecting one does not affect the others.</p>
        <table class="table table-condensed">
            <thead><tr><th>App</th><th>Connected</th><th>Last used</th><th></th></tr></thead>
            <tbody>
            @forelse ($tokens as $token)
                <tr>
                    <td>{{ $token->name }}</td>
                    <td>{{ $token->created_at->toDateString() }}</td>
                    <td>{{ $token->last_used_at?->diffForHumans() ?? 'never' }}</td>
                    <td class="text-right">
                        <form method="POST" action="{{ route('account.tokens.revoke', $token->id) }}" data-confirm="Disconnect {{ $token->name }}? Its rewarded ads stop filling from this network.">
                            @csrf
                            <button class="btn btn-xs btn-danger">Disconnect</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-muted">No connected apps. On your adserver, open <em>Liberty Network</em> and choose <em>Connect</em>.</td></tr>
            @endforelse
            </tbody>
        </table>

        <hr>

        <h4 id="security">Sign-in and security</h4>
        <div class="row">
            <div class="col-md-6">
                <h5>Email</h5>
                <p>Signed in as <strong>{{ $user->email }}</strong>.</p>
                @if ($user->pending_email)
                    <div class="alert alert-info">
                        Waiting for you to open the link we sent to <strong>{{ $user->pending_email }}</strong>.
                        <form method="POST" action="{{ route('account.email.cancel') }}" class="inline-form">
                            @csrf
                            <button type="submit" class="btn btn-link btn-xs">Cancel</button>
                        </form>
                    </div>
                @endif
                <form method="POST" action="{{ route('account.email') }}">
                    @csrf
                    @method('PUT')
                    <div class="form-group">
                        <label for="new_email">New email</label>
                        <input id="new_email" type="email" name="email" class="form-control" maxlength="255" required autocomplete="email">
                    </div>
                    <div class="form-group">
                        <label for="email_current_password">Current password</label>
                        <input id="email_current_password" type="password" name="current_password" class="form-control" required autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn btn-default">Change email</button>
                    <p class="help-block">We send a link to the new address; your email changes when you open it.</p>
                </form>
            </div>
            <div class="col-md-6">
                <h5>Password</h5>
                <form method="POST" action="{{ route('account.password') }}">
                    @csrf
                    @method('PUT')
                    <div class="form-group">
                        <label for="password_current">Current password</label>
                        <input id="password_current" type="password" name="current_password" class="form-control" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label for="password_new">New password</label>
                        <input id="password_new" type="password" name="password" class="form-control" required minlength="10" maxlength="1024" autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="password_confirm">Confirm new password</label>
                        <input id="password_confirm" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
                    </div>
                    <button type="submit" class="btn btn-default">Change password</button>
                    <p class="help-block">Signs out your other devices.</p>
                </form>
            </div>
        </div>

        <hr>

        <h4>Publisher API key</h4>
        <p>One key connects a <a href="https://github.com/greenrobotllc/adserver" rel="noopener">GreenRobot adserver</a>
            (rewarded mediation, unit lists, revenue import; enter it with <code>{{ url('/') }}</code> on the adserver's
            <em>Liberty Network</em> page) and the reporting API below.</p>
        <p>User ID: <code>{{ $user->id }}</code></p>

        @if ($newApiKey)
            <div class="alert alert-warning">
                <p><strong>Your new API key:</strong> <code>{{ $newApiKey }}</code></p>
                <p>Copy it now. It is stored hashed and will not be shown again.</p>
            </div>
        @elseif ($user->hasApiKey())
            <p>An API key is configured. Generating a new key immediately revokes the old one.</p>
        @else
            <p>You do not have an API key yet.</p>
        @endif

        <form method="POST" action="{{ route('account.api-key') }}"
              @if ($user->hasApiKey()) data-confirm="Generate a new API key? The current key will stop working." @endif>
            @csrf
            <button type="submit" class="btn btn-default">{{ $user->hasApiKey() ? 'Rotate API key' : 'Generate API key' }}</button>
        </form>

        <p>Example request:</p>
        <pre>curl -H "Authorization: Bearer YOUR_API_KEY" "{{ $apiUrl }}?date={{ $today }}"</pre>
        <p class="text-muted">Returns a CSV of your per-widget impressions, clicks and revenue for the given date.</p>
    </div>
</div>
@endsection
