@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-10 col-md-offset-1">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Dashboard</h2></div>
                <div class="panel-body">
                    @unless ($hasCampaigns || $hasSites)
                        <div class="alert alert-info">
                            <strong>Welcome!</strong>
                            @if (config('adnetwork.paid_ads'))
                                Advertisers: <a href="{{ route('campaigns.create') }}">create a campaign</a> (banner or rewarded video) and
                                <a href="{{ route('account') }}">add funds</a>.
                                Publishers and game developers: <a href="{{ route('sites.create') }}">add your site or app</a>, then create an ad unit.
                            @else
                                Game developers: <a href="{{ route('sites.create') }}">add your game</a> and create a rewarded ad unit, then
                                <a href="{{ route('campaigns.create') }}">create an exchange campaign</a> to promote your games with the credits they earn.
                            @endif
                        </div>
                    @endunless
                    <div class="row">
                        <div class="col-sm-6">
                            <h3>Advertiser <small>today</small></h3>
                            @if (config('adnetwork.paid_ads'))
                            <p>Available balance: <strong>$@money($user->advertiser_balance)</strong></p>
                            <p>Spend: <strong>$@money($spentToday + intdiv((int) $rewardedAdvertiser->cost_micros, 10000))</strong>
                                <small class="text-muted">(clicks $@money($spentToday), rewarded views ${{ number_format($rewardedAdvertiser->cost_micros / 1_000_000, 2) }})</small></p>
                            @else
                            <p>Exchange credits: <strong>{{ \App\Services\ExchangeCredits::format($user->exchange_credit_micros) }}</strong></p>
                            @endif
                            <p>Banner impressions / clicks: <strong>{{ $impressionsToday }}</strong> / <strong>{{ $clicksToday }}</strong>
                                <small class="text-muted">({{ number_format($ctrToday, 2) }}% CTR)</small></p>
                            <p>Completed rewarded views: <strong>{{ number_format((int) $rewardedAdvertiser->completions) }}</strong></p>
                        </div>
                        <div class="col-sm-6">
                            <h3>Publisher <small>today</small></h3>
                            @if (config('adnetwork.paid_ads'))
                            <p>Unpaid earnings: <strong>$@money($user->publisher_balance)</strong></p>
                            <p>Earned: <strong>${{ number_format(($earnedToday * 10000 + $rewardedPublisher->earnings_micros) / 1_000_000, 2) }}</strong>
                                <small class="text-muted">(clicks $@money($earnedToday), rewarded views ${{ number_format($rewardedPublisher->earnings_micros / 1_000_000, 2) }})</small></p>
                            @endif
                            <p>Completed rewarded views: <strong>{{ number_format((int) $rewardedPublisher->completions) }}</strong></p>
                        </div>
                    </div>
                    <p class="text-muted small">Rewarded numbers use UTC days.</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
