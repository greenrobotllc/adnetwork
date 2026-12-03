@extends('layouts.app')

@section('content')
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Dashboard</h2></div>
                <div class="panel-body">
                    <div class="row">
                        <div class="col-sm-6">
                            <h3>Advertiser Stats</h3>
                            <p>Available Balance: <strong>$@money($user->advertiser_balance)</strong></p>
                            <p>Spend Today: <strong>$@money($spentToday)</strong></p>
                            <p>Average CTR Today: <strong>{{ number_format($ctrToday, 2) }}%</strong></p>
                            <p>Ad Clicks Today: <strong>{{ $clicksToday }}</strong></p>
                            <p>Ad Impressions Today: <strong>{{ $impressionsToday }}</strong></p>
                        </div>
                        <div class="col-sm-6">
                            <h3>Publisher Stats</h3>
                            <p>Unpaid Earnings: <strong>$@money($user->publisher_balance)</strong></p>
                            <p>Earned Today: <strong>$@money($earnedToday)</strong></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
