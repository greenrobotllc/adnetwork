<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Liberty Ad Network') }}</title>
    <meta name="description" content="A self-hosted ad network: banner ads for sites and apps, rewarded video ads for games.">
    <link href="{{ asset('css/welcome.css') }}" rel="stylesheet">
</head>
<body>
<header class="top">
    <a href="{{ url('/') }}" class="brand">{{ config('app.name', 'Liberty Ad Network') }}</a>
    <nav>
        @auth
            <a href="{{ route('home') }}" class="button">Dashboard</a>
        @else
            <a href="{{ route('login') }}">Log in</a>
            <a href="{{ route('register') }}" class="button">Sign up</a>
        @endauth
    </nav>
</header>

<main>
    <section class="hero">
        <h1>Ads for websites, apps and games, on your own server.</h1>
        <p>Advertisers pay per click for banners or per completed view for rewarded video.
            Publishers earn {{ (int) round(config('adnetwork.publisher_revenue_share') * 100) }}% of every dollar.</p>
        @guest
            <p><a href="{{ route('register') }}" class="button big">Create an account</a></p>
        @endguest
    </section>

    <section class="cards">
        <article>
            <h2>Advertisers</h2>
            <ul>
                <li>Banner campaigns billed per click, with country, device and site targeting.</li>
                <li>Rewarded video campaigns billed per 1,000 <em>completed</em> views: players chose to watch.</li>
                <li>Add funds with a card; daily budgets; every creative reviewed before it runs.</li>
            </ul>
        </article>
        <article>
            <h2>Publishers</h2>
            <ul>
                <li>Add a site or app, create an ad unit, paste the code.</li>
                <li>Block advertisers you do not want; see impressions, clicks and earnings daily.</li>
                <li>API key for reports and for connecting a GreenRobot adserver.</li>
            </ul>
        </article>
        <article class="accent">
            <h2>Game developers</h2>
            <ul>
                <li>Rewarded ads for macOS, iOS, Mac Catalyst and web games: <em>watch an ad, get 50 coins</em>.</li>
                <li>The server times every view, so rewards cannot be faked; optional signed callbacks to your game server.</li>
                <li>Native Swift and JavaScript SDKs, no tracking and no advertising IDs.</li>
            </ul>
        </article>
    </section>
</main>

<footer>
    Open source:
    <a href="https://github.com/greenrobotllc/adnetwork" rel="noopener">ad network</a> ·
    <a href="https://github.com/greenrobotllc/adserver" rel="noopener">adserver</a> ·
    <a href="https://github.com/greenrobotllc/liberty-ads-sdk" rel="noopener">game SDK</a> ·
    <a href="https://github.com/greenrobotllc/ad-stack" rel="noopener">deploy</a>
</footer>
</body>
</html>
