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
`SERVICE_PASSWORD_MYSQLROOT`), and `APP_URL` comes from the app's domain (`SERVICE_URL_APP`). Set these yourself:

| Variable | |
| --- | --- |
| `APP_KEY` | Recommended. Generate with `echo "base64:$(openssl rand -base64 32)"`. If empty, one is created on first start and kept in the storage volume (`storage/app/.app_key`): back it up, it encrypts stored credentials. |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` | **Required in production:** new accounts confirm their email before they can use the network, and password reset and email changes also go by email. With `log` (the default) nothing is delivered. SendGrid example: `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.sendgrid.net`, `MAIL_PORT=587`, `MAIL_USERNAME=apikey`, `MAIL_PASSWORD=` a Mail Send–only API key, and a `MAIL_FROM_ADDRESS` on a domain authenticated in SendGrid. Emails are sent by the `worker` service and retried on errors. |
| `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET` | Advertiser deposits (Stripe Checkout). Add a webhook to `https://<domain>/stripe/webhook` for `checkout.session.completed` and `checkout.session.async_payment_succeeded`. |
| `ADNETWORK_PUBLISHER_REVENUE_SHARE` | Publisher share, default `0.70`. |
| `ADNETWORK_AUTO_APPROVE_APPS` | `true` to serve ads on apps created through *Connect* without admin review (default `false`). |
| `ADNETWORK_PAID_ADS` | `false` runs the network on the ad exchange alone, and no money moves: existing cash campaigns stop serving, clicks and rewarded views are not billed, new campaigns are rewarded exchange campaigns, new deposits are refused, and pages show credits instead of money. A deposit Stripe already confirmed is still credited. Default `true`. Nothing is deleted when it changes, so cash campaigns serve again when it is turned back on. |
| `ADNETWORK_EXCHANGE_CREDITS_PER_VIEW`, `ADNETWORK_EXCHANGE_EARN_RATE`, `ADNETWORK_EXCHANGE_STARTER_CREDITS` | Ad exchange: credits an exchange view costs (default `1`), the share the showing app earns (`0.8`), and the one-time credits a member gets when their first app is approved (`100`). |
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

With the bundled database, two volumes hold everything: `mysql` (the database) and `storage` (uploaded creatives
and, if you did not set `APP_KEY`, the generated key in `storage/app/.app_key`). Back up both, and keep copies off
the server.

- **External database** (see *Using another database*): the database task below does not apply, because there is no
  `mysql` service. Use your provider's backups (Coolify-managed databases have scheduled S3 backups) and test a
  restore. The storage task still applies.
- **Creatives on S3** (`FILESYSTEM_DISK=s3`): uploads live in the bucket, not in the `storage` volume. Protect the
  bucket separately (versioning or replication with your provider) and restore it alongside the database.

**Database** (first). Add a Coolify **Scheduled task** on the `mysql` service, for example daily at 03:00.
It fails (and Coolify reports the failure) if the dump fails, only a complete dump gets the final file name, and
local copies older than 7 days are removed:

```bash
bash -o pipefail -c 'f=/var/lib/mysql/backup-$(date +%F).sql.gz; mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction "$MYSQL_DATABASE" | gzip > "$f.partial" && mv "$f.partial" "$f" && find /var/lib/mysql -maxdepth 1 -name "backup-*.sql.gz" -mtime +7 -delete'
```

**Storage** (after the database). Add a scheduled task on the `app` service at a later time, e.g. 03:30. Running it
after the dump means every creative in the dump also has its file in the archive (a file is saved before its
record); an upload between the two runs only leaves an extra file.

```bash
sh -c 'f=/app/storage/backup-$(date +%F).tgz; tar czf "$f.partial" -C /app/storage --exclude="backup-*" app && mv "$f.partial" "$f" && find /app/storage -maxdepth 1 -name "backup-*.tgz" -mtime +7 -delete'
```

**Off the server.** Copy both files elsewhere every day, e.g. from the host with `docker cp` or an rclone job
(Coolify's *Persistent Storage* tab shows each volume's name). The 7-day local retention above keeps the volumes
from filling up; only shorten it once the off-server copy is verified.

**Restore** into a fresh deployment, with traffic blocked until the end:

1. Put the app in maintenance mode (requests get a 503 while you work) and stop the `worker` and `scheduler`
   services (they would otherwise run against a half-restored database):

   ```bash
   docker exec <app container> php artisan down
   ```

2. Check both files, and stop here if either check fails:

   ```bash
   gzip -t backup.sql.gz && tar tzf backup.tgz >/dev/null && echo "backups OK"
   ```

3. Restore the database and the storage volume. The import stops with an error if decompression fails:

   ```bash
   bash -o pipefail -c 'gunzip -c backup.sql.gz | docker exec -i <mysql container> sh -c "mysql -uroot -p\"\$MYSQL_ROOT_PASSWORD\" \"\$MYSQL_DATABASE\""'
   docker cp backup.tgz <app container>:/tmp/ && docker exec <app container> tar xzf /tmp/backup.tgz -C /app/storage
   ```

   If either command fails, fix the cause and repeat step 3 on an empty database; do not go on.
4. Use the old deployment's key:
   - it had an `APP_KEY` variable: set `APP_KEY` to that same value;
   - it used a generated key: make sure `APP_KEY` is **empty** (a value set here wins over the restored
     `storage/app/.app_key`).

   Without the old key, stored credentials cannot be decrypted.
5. **Restart `app`, `worker` and `scheduler`** (in Coolify: *Redeploy* if you changed `APP_KEY`, otherwise *Restart*).
   Running processes and their cached configuration still hold the key generated before the restore; on restart the
   entrypoint loads the right key and rebuilds the cache. (The app stays in maintenance mode, so its health check
   answers 503 and the worker and scheduler wait for step 6 before starting.)
6. Let traffic back in:

   ```bash
   docker exec <app container> php artisan up
   ```

## Using another database

To use a Coolify-managed MySQL (with Coolify's own S3 backups) or any external one:

1. Set `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` and `DB_PASSWORD` in the environment variables.
2. In `docker-compose.yml`, delete the `mysql` service, the `mysql` volume, and the `depends_on: mysql`
   block under `app` (Compose rejects a dependency on a service that no longer exists).

## Without Coolify

The same file works with plain Docker: `docker compose up -d --build`, after setting the variables
above in a `.env` next to it and publishing port 8080 behind your own TLS proxy.
