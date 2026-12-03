<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name', 'Liberty Ad Network') }}</title>
    <style>
        html, body { background-color: #fff; color: #636b6f; font-family: sans-serif; height: 100vh; margin: 0; }
        .full-height { height: 100vh; }
        .flex-center { align-items: center; display: flex; justify-content: center; }
        .position-ref { position: relative; }
        .top-right { position: absolute; right: 10px; top: 18px; }
        .content { text-align: center; }
        .title { font-size: 84px; font-weight: 100; }
        .links > a { color: #636b6f; padding: 0 25px; font-size: 12px; font-weight: 600; letter-spacing: .1rem; text-decoration: none; text-transform: uppercase; }
        .m-b-md { margin-bottom: 30px; }
    </style>
</head>
<body>
<div class="flex-center position-ref full-height">
    <div class="top-right links">
        @auth
            <a href="{{ route('home') }}">Home</a>
        @else
            <a href="{{ route('login') }}">Login</a>
            <a href="{{ route('register') }}">Register</a>
        @endauth
    </div>

    <div class="content">
        <div class="title m-b-md">{{ config('app.name', 'Liberty Ad Network') }}</div>
        <div class="links">
            <a href="https://github.com/greenrobotllc/adnetwork" rel="noopener">GitHub</a>
        </div>
    </div>
</div>
</body>
</html>
