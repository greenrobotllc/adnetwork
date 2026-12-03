@extends('layouts.app')

@section('content')
@php($site = $widget->site)
<div class="container">
    <div class="row">
        <div class="col-md-8 col-md-offset-2">
            <div class="panel panel-default">
                <div class="panel-heading"><h2>Ad unit "{{ $widget->name }}" Details</h2></div>
                <div class="panel-body">
                    <p><a href="{{ route('widgets.edit', $widget) }}">Edit</a> | <a href="{{ route('sites.content', $site) }}">Back to site</a></p>

                    <h3>Details</h3>
                    @unless ($widget->isRewarded())
                        <p>Ad unit ID: <code>{{ $widget->id }}</code></p>
                    @endunless
                    <p>Site: {{ $site->name }} ({{ $site->approval_status }})</p>
                    <p>Platform: {{ \App\Models\Site::PLATFORMS[$site->platform] ?? $site->platform }}</p>
                    @unless ($site->isApproved())
                        <div class="alert alert-warning">Ads are served once the site has been approved.</div>
                    @endunless

                    @if ($widget->isRewarded())
                        <h3>Rewarded unit</h3>
                        <p>Unit key: <code>{{ $widget->public_key }}</code> &middot; reward {{ $widget->reward_amount }} {{ $widget->reward_type }} &middot; up to {{ $widget->rewards_per_device_per_day }} per player per day</p>
                        <p>Use the <a href="https://github.com/greenrobotllc/liberty-ads-sdk" rel="noopener">LibertyAds SDK</a>. To mediate with other sources, add this unit to a rewarded zone on your GreenRobot adserver instead.</p>
<textarea class="code-snippet" readonly rows="5">// Swift (macOS, iOS, Mac Catalyst)
LibertyAds.configure(serverURL: URL(string: "{{ url('/') }}")!)
let ad = RewardedAd(unitID: "{{ $widget->public_key }}")
try await ad.load()
if case .rewarded(let r) = try await ad.present() { coins += r.amount }</textarea>
<textarea class="code-snippet" readonly rows="4">// JavaScript (web, Capacitor, WebView2)
const ad = new RewardedAd({ serverURL: '{{ url('/') }}', unitID: '{{ $widget->public_key }}' });
await ad.load();
const r = await ad.show(); if (r.rewarded) coins += r.reward.amount;</textarea>
                        <h4>Through your GreenRobot adserver (recommended)</h4>
                        <ol>
                            <li>On your <a href="{{ route('account') }}">Account</a> page, create an API key.</li>
                            <li>In the adserver's admin, open <em>Liberty Network</em> and enter <code>{{ url('/') }}</code> and the key.</li>
                            <li>This unit then appears there: add it to a rewarded zone and put the zone key (<code>rz_…</code>) in your game.
                                The adserver falls back to your house ads whenever this network has nothing to show.</li>
                        </ol>
                        <details>
                            <summary>Callback / receipt secret</summary>
                            <p>Verifies the HMAC-SHA256 signature of reward callbacks and receipts. Keep it on your server.</p>
                            <code style="word-break: break-all">{{ $widget->secret }}</code>
                            <form method="POST" action="{{ route('widgets.secret', $widget) }}" onsubmit="return confirm('Rotate the secret?')">
                                @csrf
                                <button type="submit" class="btn btn-warning btn-xs">Rotate secret</button>
                            </form>
                        </details>
                        @if ($rewardedStats)
                            <h3>Last 7 days</h3>
                            <table class="table table-condensed">
                                <tr><th>Requests</th><th>Fill</th><th>Completed views</th><th>Clicks</th><th>Earnings</th></tr>
                                <tr>
                                    <td>{{ number_format($rewardedStats->requests) }}</td>
                                    <td>{{ $rewardedStats->requests ? round(100 * $rewardedStats->fills / $rewardedStats->requests).'%' : '–' }}</td>
                                    <td>{{ number_format($rewardedStats->completions) }}</td>
                                    <td>{{ number_format($rewardedStats->clicks) }}</td>
                                    <td>${{ number_format($rewardedStats->earnings_micros / 1_000_000, 2) }}</td>
                                </tr>
                            </table>
                        @endif
                    @else
                    @if ($site->platform === 'android')
                        <h3>Initialization Code</h3>
                        <p>Use this code in your Application class.</p>
                        <textarea class="embed-code" readonly>GreenRobotAds.initialize(this, "https://YOUR-ADSERVER/getadmobile/ZONE_ID");</textarea>
                    @endif

                    <h3>Ad Code</h3>
                    <p>Use this code where you want to show your ad view.</p>
                    @if ($site->platform === 'android')
<textarea class="embed-code" readonly>GreenRobotAdView adView = (GreenRobotAdView) findViewById(R.id.gr_adview);
adView.setAdUnitId("{{ $widget->id }}");</textarea>
                    @elseif ($site->platform === 'ios')
<textarea class="embed-code" readonly>#import "GreenRobotAdView.h"
@@property (nonatomic, retain) GreenRobotAdView *adView;
if (!self.adView) {
    self.adView = [[GreenRobotAdView alloc] initWithRootViewController:self withWidgetID:@"{{ $widget->id }}"];
}</textarea>
                    @else
<textarea class="embed-code" readonly><iframe width="728" height="90" scrolling="no" frameborder="0" src="{{ $adUrl }}"></iframe></textarea>
                    @endif

                    <h3>Preview</h3>
                    <iframe width="728" height="90" scrolling="no" frameborder="0" title="Ad preview" src="{{ $adUrl }}"></iframe>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
