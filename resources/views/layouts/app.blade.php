<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Liberty Ad Network') }}</title>

    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    <link href="{{ asset('css/adnetwork.css') }}" rel="stylesheet">
    <script src="{{ asset('js/adnetwork.js') }}" defer></script>
</head>
<body>
<div id="app">
    <nav class="navbar navbar-default navbar-static-top">
        <div class="container">
            <div class="navbar-header">
                <a class="navbar-brand" href="{{ auth()->check() ? route('home') : url('/') }}">
                    {{ config('app.name', 'Liberty Ad Network') }}
                </a>
            </div>

            @auth
                <ul class="nav nav-tabs main-nav">
                    <li role="presentation" @class(['active' => request()->routeIs('home')])>
                        <a href="{{ route('home') }}">HOME</a>
                    </li>
                    <li role="presentation" @class(['active' => request()->routeIs('campaigns.*', 'ads.*', 'campaign_blocks.*', 'targetonly.*')])>
                        <a href="{{ route('campaigns.index') }}">ADVERTISER CAMPAIGNS</a>
                    </li>
                    <li role="presentation" @class(['active' => request()->routeIs('sites.*', 'widgets.*', 'blocks.*')])>
                        <a href="{{ route('sites.index') }}">PUBLISHER SITES / APPS</a>
                    </li>
                    <li role="presentation" @class(['active' => request()->routeIs('account')])>
                        <a href="{{ route('account') }}">ACCOUNT</a>
                    </li>
                    @can('admin')
                        <li role="presentation" @class(['active' => request()->routeIs('admin.*')])>
                            <a href="{{ route('admin.index') }}">ADMIN</a>
                        </li>
                    @endcan
                </ul>
            @endauth

            <ul class="nav navbar-nav navbar-right">
                @guest
                    <li><a href="{{ route('login') }}">Login</a></li>
                    <li><a href="{{ route('register') }}">Register</a></li>
                @else
                    <li class="navbar-text">{{ auth()->user()->name }}</li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}" class="navbar-form">
                            @csrf
                            <button type="submit" class="btn btn-link">Logout</button>
                        </form>
                    </li>
                @endguest
            </ul>
        </div>
    </nav>

    @auth
        <div class="container text-center balances">
            @if (config('adnetwork.paid_ads'))
                @if ($isAdvertiser && $advertiserBalance <= 0)
                    <p>Low account balance. <a href="{{ route('account') }}">Deposit funds</a> to continue advertising.</p>
                @endif
                <p>
                    Advertiser Balance: $@money($advertiserBalance) |
                    Publisher Balance: $@money($publisherBalance) |
                    <a href="{{ route('account') }}#exchange">Exchange Credits: {{ \App\Services\ExchangeCredits::format($exchangeCredits) }}</a>
                </p>
            @else
                <p><a href="{{ route('account') }}#exchange">Exchange Credits: {{ \App\Services\ExchangeCredits::format($exchangeCredits) }}</a></p>
            @endif
        </div>
    @endauth

    <div class="container">
        @include('partials.flash')
    </div>

    @yield('content')
</div>

<div class="footer" id="footer">
    <a href="https://greenrobot.com/support" rel="noopener">Support</a> &nbsp;|&nbsp;
    <a href="https://greenrobot.com/contact" rel="noopener">Contact Us</a> &nbsp;|&nbsp;
    <a href="https://medium.com/@greenrobotllc" rel="noopener">Blog</a> &nbsp;|&nbsp;
    <a href="https://greenrobot.com/dmca" rel="noopener">DMCA</a> &nbsp;|&nbsp;
    <a href="https://greenrobot.com/privacy" rel="noopener">Privacy</a> &nbsp;|&nbsp;
    <a href="https://greenrobot.com/terms" rel="noopener">Terms</a>
</div>
</body>
</html>
