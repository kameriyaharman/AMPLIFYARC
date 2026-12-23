# Amplifyarc Trading

Customer website and one admin portal for a real estate business: listings, approvals, CRM, site visits, sale and rental deals, tenancies, rent collection, owner payouts, brokerage, commission and reports.

Built with Laravel 13 (PHP 8.3), MySQL 8 (or MariaDB 10.6+), Blade, Alpine.js and Tailwind CSS. There is no separate Node server, so it runs on ordinary Linux or cPanel hosting.

## Run it locally

```bash
composer install
cp .env.example .env          # set DB_*, ADMIN_EMAIL and ADMIN_PASSWORD
php artisan key:generate
php artisan migrate --seed    # SEED_DEMO=true and DEMO_PASSWORD=... also load sample records
npm ci && npm run build
php artisan serve
```

The website is at `/`, the admin portal at `/admin`.

Tests use a separate, empty database called `amplifyarc_test`: `php artisan test`.

## Settings that matter

| Variable | Meaning |
|---|---|
| `APP_KEY` | Encrypts sessions and saved API keys. Keep the same value when you move servers. |
| `APP_URL` | Full address, starting with https |
| `DB_*` | MySQL connection |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | First super admin. Used only while no super admin exists. |
| `SEED_DEMO`, `DEMO_PASSWORD` | Sample records and sample employees. Use for testing only. |
| `FILES_DRIVER` | `local`, or `s3` with the `AWS_*` values for cloud storage |

Company details, brokerage, commission, fees, reminders, categories, localities, WhatsApp, SMS, email and map keys are set in the portal under Settings.

## Railway

The `Dockerfile` is used as it is. Add a MySQL service, set the variables above with `APP_ENV=production`, `APP_DEBUG=false` and `LOG_CHANNEL=stderr`, and attach a volume at `/var/www/html/storage/app`. Uploads and backups live there. The health check path is `/up`. Migrations and the scheduler start with the container.

## Linux or cPanel hosting

Needs PHP 8.3 or newer with `pdo_mysql`, `gd`, `exif`, `zip`, `mbstring`, `dom` and `fileinfo`.

1. On your computer run `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`. Upload everything except `node_modules`, `tests` and `.git`.
2. Point the domain at the `public` folder. If the host does not allow that, put the project in `public_html`; the `.htaccess` in the project folder sends visitors to `public`.
3. Create a MySQL database and user. Copy `.env.example` to `.env` and fill it in with `APP_ENV=production`, `APP_DEBUG=false` and the same `APP_KEY` as before.
4. New database: `php artisan migrate --seed --force`. Moving from Railway: import the backup instead (below) and run `php artisan migrate --force`.
5. Make `storage` and `bootstrap/cache` writable, then run `php artisan optimize`. Run it again after every change to `.env`.
6. Add one cron job. It runs reminders, alerts, emails and the nightly backup:

   ```
   * * * * * cd /home/USER/amplifyarc && php artisan schedule:run >/dev/null 2>&1
   ```

7. Turn on the free SSL certificate in the hosting panel.

To bring uploaded files along, copy `storage/app/public` and `storage/app/private`.

## Backups

A compressed copy of the database is written every night at 2 AM to `storage/app/backups` and the latest 14 are kept. A super admin can download them in Settings, Backups. Restore one with:

```bash
gunzip -c amplifyarc-YYYY-MM-DD-HHMMSS.sql.gz | mysql -u USER -p DATABASE
```

Saved API keys can be read only with the `APP_KEY` they were saved with.

## Leads from Facebook, Google Ads and portals

Settings, Integrations creates a private address. Send it a POST request:

```json
{ "name": "Asha", "phone": "9876543210", "source": "facebook", "property_code": "AAT-P-1001", "budget": 5000000, "message": "..." }
```

`source` is one of `facebook`, `instagram`, `google_ads`, `portal`, `whatsapp`, `website`, `phone`, `referral`. Zapier, Make or Pabbly can connect the ad accounts to this address.

## How the money is worked out

- 15 days' rent is half of one month's rent.
- Commission is earned in step with the brokerage actually received.
- Company earnings = brokerage received + management fees − commission earned. Rent, deposits and owner payouts are kept separate.
- Rates are copied onto a deal when it is recorded, so later changes in Settings do not touch it.
- Payments are never deleted. A wrong entry is reversed with a reason and stays visible.

## Photos

The photos in `public/demo` and `public/photos` come from [Unsplash](https://unsplash.com/license), free for commercial use. `public/demo` is used only by the sample listings.
