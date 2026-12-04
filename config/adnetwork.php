<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Publisher revenue share
    |--------------------------------------------------------------------------
    |
    | Fraction of every billed click that is credited to the publisher (the
    | owner of the site / widget that displayed the ad). The rest is kept by
    | the network. Used for crediting balances AND for every report, so it
    | is the single source of truth for the split.
    |
    */

    'publisher_revenue_share' => (float) env('ADNETWORK_PUBLISHER_REVENUE_SHARE', 0.70),

    /*
    | Paid ads (money): deposits, cash campaigns and the money figures. Off, the
    | network runs on the ad exchange alone and no money moves: cash campaigns
    | stop serving, clicks and rewarded views are not billed, new campaigns are
    | rewarded exchange campaigns, new deposits are refused and the pages show
    | credits instead of balances. (A deposit Stripe already confirmed is still
    | credited.) Nothing is deleted; turn it back on once payments are set up.
    */
    'paid_ads' => (bool) env('ADNETWORK_PAID_ADS', true),

    /*
    |--------------------------------------------------------------------------
    | Ad exchange (rewarded)
    |--------------------------------------------------------------------------
    |
    | An exchange campaign pays credits_per_view credits for each completed
    | view on another member's app; that app's owner earns earn_rate of it
    | (the rest is the network's share, which funds starter credits). Members
    | get starter_credits once, when their first app is approved. Credits have
    | no cash value.
    |
    */

    'exchange' => [
        'credits_per_view' => (float) env('ADNETWORK_EXCHANGE_CREDITS_PER_VIEW', 1),
        'earn_rate' => (float) env('ADNETWORK_EXCHANGE_EARN_RATE', 0.8),
        'starter_credits' => (float) env('ADNETWORK_EXCHANGE_STARTER_CREDITS', 100),
    ],

    /*
    | Advertiser balance (in cents) below which an advertiser's campaigns are
    | paused with the "account_low_funds" status.
    */
    'low_balance_threshold_cents' => (int) env('ADNETWORK_LOW_BALANCE_THRESHOLD_CENTS', 100),

    /*
    | How long (minutes) a signed click URL handed out with an impression
    | stays valid.
    */
    'click_url_ttl_minutes' => (int) env('ADNETWORK_CLICK_URL_TTL_MINUTES', 1440),

    /*
    | A second click on the same ad + widget from the same IP inside this
    | window (minutes) is redirected but not billed.
    */
    'click_dedupe_minutes' => (int) env('ADNETWORK_CLICK_DEDUPE_MINUTES', 60),

    /*
    | Advertiser deposit limits (in cents) for Stripe Checkout.
    */
    'deposit_min_cents' => (int) env('ADNETWORK_DEPOSIT_MIN_CENTS', 500),
    'deposit_max_cents' => (int) env('ADNETWORK_DEPOSIT_MAX_CENTS', 1000000),
    'currency' => env('ADNETWORK_CURRENCY', 'usd'),

    /*
    | Maximum upload size (kilobytes) for ad creative images.
    */
    'max_image_kb' => (int) env('ADNETWORK_MAX_IMAGE_KB', 2048),

    // Largest rewarded video / image upload (KB). PHP's upload_max_filesize must allow it.
    // Approve apps created through the publisher API (Connect) without admin review.
    'auto_approve_apps' => (bool) env('ADNETWORK_AUTO_APPROVE_APPS', false),

    // Reward callbacks may only reach public https addresses (SSRF guard).
    // Set true only for local development against a game server on your machine.
    'reward_callbacks_allow_private' => (bool) env('REWARD_CALLBACKS_ALLOW_PRIVATE', false),

    'max_media_kb' => (int) env('ADNETWORK_MAX_MEDIA_KB', 102400),

    /*
    | Optional request header that carries the visitor's ISO country code
    | (e.g. "CF-IPCountry" behind Cloudflare). Only set this when the header
    | is added by a proxy you control; otherwise GeoIP is used.
    */
    'country_header' => env('ADNETWORK_COUNTRY_HEADER'),

    /*
    | Proxies whose X-Forwarded-* headers are trusted: "*" for all, or a
    | comma separated list of IPs/CIDRs. Leave empty when not behind a proxy.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

];
