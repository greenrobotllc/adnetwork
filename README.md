Warning: I have not used this adnetwork in production for quite some time as I don't have enough impressions to warrant it. The 2026 Laravel 13 modernization is covered by an automated test suite, but has not been run against real traffic yet.

# adnetwork
Liberty Ad Network - a self-hosted advertising network: advertisers fund an
account and run CPC banner campaigns or rewarded video campaigns, publishers add
sites, apps and games, embed ad widgets or rewarded units, and earn a share of
every click and completed rewarded view.

![Landing page](sampleimages/landing.png)

| Advertiser campaigns (banner and rewarded) | A rewarded ad unit for a Mac game |
| --- | --- |
| ![Campaigns](sampleimages/campaigns.png) | ![Rewarded unit](sampleimages/rewarded-unit.png) |

# Requirements

- PHP 8.3 or newer (with pdo_sqlite or pdo_mysql, mbstring, openssl, gd or imagick for image validation)
- Composer 2
- MySQL 8 / MariaDB 10.6+ for production (SQLite works for development and tests)
- A Stripe account for advertiser deposits
- Built on Laravel 13. There is no JavaScript build step.

# How to install

**Coolify (recommended):** use the included `docker-compose.yml` with Coolify's Docker Compose build pack
(app, queue worker, scheduler, MySQL); see [docs/coolify.md](docs/coolify.md). Manual install:

```sh
composer install
cp .env.example .env          # then edit .env (see the comments in the file)
php artisan key:generate
php artisan migrate           # SQLite: touch database/database.sqlite first
php artisan storage:link      # only when FILESYSTEM_DISK=public
```

Register an account in the web UI, then make it an admin:

```sh
php artisan adnetwork:make-admin you@example.com
```

Run the scheduler from cron (recalculates ad weights hourly and resets daily
campaign budgets at midnight):

```
* * * * * cd /path/to/adnetwork && php artisan schedule:run >> /dev/null 2>&1
```

For local development `php artisan serve` is enough; `php artisan db:seed`
creates demo accounts (admin@example.com, advertiser@example.com,
publisher@example.com, password `password`) when `APP_ENV=local`: a banner
and a rewarded video campaign, a web site with a banner unit, and a macOS game
with a rewarded unit.

To run it together with a GreenRobot adserver, check out
[adserver](https://github.com/greenrobotllc/adserver) next to this repository
and run `./scripts/dev-with-network.sh` there: it starts both apps already
connected, with demo data.

## Configuration notes

- **Ad images** are stored on the default filesystem disk (`FILESYSTEM_DISK`).
  `public` stores them under `storage/app/public`; `s3` uses the `AWS_*`
  settings. On S3, objects under `images/` must be publicly readable (bucket
  policy or a CDN via `AWS_URL`).
- **Stripe**: set `STRIPE_KEY`, `STRIPE_SECRET` and create a webhook endpoint
  for `https://<your-host>/stripe/webhook` with the events
  `checkout.session.completed` and `checkout.session.async_payment_succeeded`;
  put its signing secret in `STRIPE_WEBHOOK_SECRET`. Balances are only
  credited by the verified webhook.
- **Revenue share**: `ADNETWORK_PUBLISHER_REVENUE_SHARE` (default `0.70`) is
  the publisher's share of each click. Money is stored as integer cents.
- **Behind a proxy / load balancer**: set `TRUSTED_PROXIES` so client IPs
  (click de-duplication, rate limits) and HTTPS detection are correct.
- **Production**: `APP_ENV=production`, `APP_DEBUG=false`, serve over HTTPS
  (`SESSION_SECURE_COOKIE=true`), then `php artisan optimize`.
- Before using this network for real transactions, replace the footer links
  (Support, Contact Us, Blog, DMCA, Privacy, Terms) in
  `resources/views/layouts/app.blade.php` with your own.

## Publisher reporting API

Generate an API key on the Account page, then:

```sh
curl -H "Authorization: Bearer YOUR_API_KEY" "https://<your-host>/api/publisher_reports?date=2026-12-01"
```

It returns a CSV of per-widget impressions, clicks and revenue. The old
`?user_id=...&publisher_api_key=...` form still works but is deprecated.

## Rewarded ads (games)

- **Advertisers** create a campaign with format *Rewarded*, bid in USD per 1,000
  completed views, and upload a video (MP4/H.264 plays everywhere) or image with its
  length and the seconds after which a view is billable. Creatives are reviewed by an
  admin like banner ads.
- **Publishers** add their game as a site (platforms include macOS and Windows), create
  an ad unit with format *Rewarded*, and set the reward (e.g. 50 coins), a per-player daily
  cap and an optional HMAC-signed server callback. The unit page shows its key (`ru_…`)
  and the SDK snippet.
- **Billing** happens when the server confirms the view: the advertiser is debited the
  per-view price and the publisher credited `ADNETWORK_PUBLISHER_REVENUE_SHARE` of it.
  Prices are tracked in micros (1 USD = 1,000,000) with the sub-cent remainder carried
  per account, so rounding never loses money. Rewarded spend counts toward the daily
  budget.
- **Games** use the [LibertyAds SDK](https://github.com/greenrobotllc/liberty-ads-sdk)
  (Swift for macOS/iOS/Mac Catalyst, JavaScript for web/Capacitor/WebView2), straight
  against this network or through a GreenRobot
  [adserver](https://github.com/greenrobotllc/adserver), which mediates between this
  network and its own house ads.

API (see the SDK's `docs/PROTOCOL.md`):

| Endpoint | Auth | Use |
| --- | --- | --- |
| `GET /api/v1/rewarded/{ru_key}/ad` | none (public unit key) | game SDK asks for an ad |
| `POST /api/v1/rewarded/i/{token}/start` · `/complete` · `GET …/click` | impression token | viewing |
| `POST /api/v1/mediation/rewarded/{ru_key}/ad` | publisher API key | an adserver asks on a player's behalf |
| `GET /api/v1/publisher/units` · `/report?date=` | publisher API key | adserver unit picker and hourly revenue import |
| `GET /connect/authorize` · `POST /api/v1/connect/token` | publisher sign-in + PKCE | an adserver's one-click **Connect** (issues it its own token) |
| `GET/POST /api/v1/publisher/sites` · `POST …/sites/{id}/units` · `GET /api/v1/publisher/me` | publisher API key | adserver *Set up a game*: create apps and rewarded units |

**Connecting adservers.** A GreenRobot adserver's admin presses *Connect* on its *Liberty Network* page, signs in (or
signs up) here and approves. The adserver gets its own revocable token, listed under **Connected apps** on the
publisher's Account page, and can then create apps and rewarded units through the API. Apps created that way wait for
admin approval like any other (`ADNETWORK_AUTO_APPROVE_APPS=true` skips that).

Upload size for creatives is `ADNETWORK_MAX_MEDIA_KB` (100 MB); PHP's
`upload_max_filesize`/`post_max_size` must allow it (the Docker image does).

## Tests

```sh
php artisan test
```

# FAQ
Question: How to access admin panel? What is login or password?

Answer: Register as a normal user, then run
`php artisan adnetwork:make-admin your@email` on the server. The ADMIN link
appears in the navigation.

---

Question: How do I display errors in development?

Answer: In your .env file, set APP_DEBUG to true.

---

Question: How do I turn off the display of errors in production?

Answer: In your .env file, set APP_DEBUG to false (the default).


### Sponsored by GreenRobot LLC

**GreenRobot Sites:**

- [GreenRobot LLC Homepage](https://greenrobot.com) - GreenRobot LLC Homepage
- [Robot Designs](https://robots.greenrobot.com) - Check out thousands of robot designs
- [AI Careers](https://aicareers.greenrobot.com) - Find thousands of Artificial Intelligence and Machine Learning (AI/ML) careers. Updated every few hours with new jobs from VC funded companies.
- [Longevity](https://longevity.greenrobot.com) - Information, research and interactive tools focused on longevity.
- [Launch Day](https://launchday.greenrobot.com) - Get your site ready for launch with this collaborative marketing and tech validation check list.
- [Remote Dev Jobs](https://remotedevjobs.greenrobot.com) - Find thousands of Remote Developer/Engineer jobs. Updated every few hours with new jobs from VC funded companies.
- [Mental Health Lawyers](https://mentalhealthlawyers.greenrobot.com) - Directory of Mental Health Lawyers in the USA for involuntary commitment and guardianship issues.
- [3D Web Games](https://3dwebgames.com) - Discover 3D web games in this curated directory in the style of a video game store/Blockbuster.
- [3D Tank Battle](https://3dtankbattle.com) - Fun free tank survival game. No login or app required.
- [Cartoonify](https://cartoonify.greenrobot.com) - Turn Yourself Into A Cartoon for Free.
- [Job Search](https://jobsearch.greenrobot.com) - Discover jobs at portfolio companies backed by Venture Capitalists
- [Wizard Writer](https://wizardwriter.greenrobot.com) - Automatically write blog posts
- [Pirate Game](https://pirates.greenrobot.com) - Ahoy! Sail the high seas in this pirate game.
- [Open Space Game](https://openspace.greenrobot.com) - Explore space in this open source space game for iOS and Mac.


