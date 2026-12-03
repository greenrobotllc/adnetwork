# Deploying Liberty Ad Network with Coolify

The repository ships a `docker-compose.yml` made for Coolify's **Docker Compose** build pack:
the app (FrankenPHP on port 8080), a queue worker, the scheduler and MySQL 8.4, with health
checks and persistent volumes. Migrations run on every deploy.

## 1. Create the resource

1. In Coolify: **+ New → Public repository** (or your fork through the GitHub app).
   Repository `https://github.com/greenrobotllc/adnetwork`, branch `master`.
2. **Build pack: Docker Compose**, compose file `/docker-compose.yml`.
3. On the **app** service, set the domain (e.g. `https://adnetwork.example.com`). Coolify issues the TLS
   certificate and routes it to port 8080. The other services need no domain.

## 2. Environment variables

Coolify generates the database user and passwords (`SERVICE_USER_MYSQL`, `SERVICE_PASSWORD_MYSQL`,
`SERVICE_PASSWORD_MYSQLROOT`) and `APP_URL` from the domain. Set these yourself:

| Variable | |
| --- | --- |
| `APP_KEY` | Recommended. Generate with `echo "base64:$(openssl rand -base64 32)"`. If empty, one is created on first start and kept in the storage volume (`storage/app/.app_key`): back it up, it encrypts stored credentials. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | Password reset and notifications (`log` by default). |
| `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Advertiser deposits (Stripe Checkout). Add a webhook to `https://<domain>/stripe/webhook` for `checkout.session.completed` and `checkout.session.async_payment_succeeded`. |
| `ADNETWORK_PUBLISHER_REVENUE_SHARE` | Publisher share, default `0.70`. |
| `ADNETWORK_AUTO_APPROVE_APPS` | `true` to serve ads on apps created through *Connect* without admin review (default `false`). |
| `REWARD_CALLBACKS_ALLOW_PRIVATE` | Keep `false` in production (reward callbacks may only reach public https addresses). |

## 3. Deploy

Press **Deploy**. The app container runs `php artisan migrate --force` before it starts serving;
the worker and scheduler start once the app is healthy.

## 4. Create the admin

In Coolify, open the **app** service → **Terminal**, then:

```bash
php artisan adnetwork:make-admin you@example.com   # after signing up on the site
```

## After the first deploy

1. Sign up on the site, then make yourself admin (step 4).
2. Approve publishers' apps under **Admin**, and advertisers' creatives.
3. Adservers connect with one click: their admin presses **Connect** on the adserver's *Liberty Network* page, signs in here and approves. Connected adservers are listed (and can be disconnected) on each publisher's **Account** page.

## Backups

The data lives in two volumes: `mysql` (database) and `storage` (uploaded creatives, the generated
`APP_KEY`). Add a Coolify **Scheduled task** on the `mysql` service, e.g. daily
`sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction $MYSQL_DATABASE | gzip > /var/lib/mysql/backup-$(date +%F).sql.gz'`,
and copy backups off the server (or use a Coolify-managed MySQL resource with S3 backups instead of the
bundled one: remove the `mysql` service and set `DB_HOST`, `DB_USERNAME`, `DB_PASSWORD`).

## Without Coolify

The same file works with plain Docker: `docker compose up -d --build`, after setting the variables
above in a `.env` next to it and publishing port 8080 behind your own TLS proxy.
