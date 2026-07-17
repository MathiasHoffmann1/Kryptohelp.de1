# CryptoVault SQL + PHP Deployment

This project now uses:

- React/Vite frontend
- PHP API at `/api/db.php`
- MySQL database imported through phpMyAdmin

`localStorage` is only a browser cache/session helper now. Shared wallet data, admin approvals, transfers, users, prices, investments, online presence, and call signaling are saved through PHP into MySQL.

## 1. Create The Database

In your hosting panel or phpMyAdmin:

1. Create a MySQL database, for example `cryptovault`.
2. Create or choose a MySQL user.
3. Give that user full permissions on the database.
4. Open phpMyAdmin and select the database.
5. Import this file:

```txt
database/cryptovault_schema.sql
```

That creates the tables and imports the current starter users/prices.

For an existing deployed database, run `database/remove_kyc.sql` once to drop old KYC storage.

Also run this once after deploying the hardened API if the site was live before this change:

```txt
database/security_hardening.sql
```

That clears previously stored bank-password values from MySQL.

If the hosting database user does not have permission to create tables automatically, also import:

```txt
database/add_call_service_state.sql
```

This table is shared by all PHP workers and is required for reliable `Online Users` and browser calls.

## 2. Configure PHP Database Login

Edit this file before upload or directly on the server:

```txt
public/api/config.php
```

Change:

```php
const DB_HOST = 'localhost';
const DB_NAME = 'cryptovault';
const DB_USER = 'YOUR_DATABASE_USER';
const DB_PASS = 'YOUR_DATABASE_PASSWORD';
```

Most shared hosts use `localhost` for `DB_HOST`.

Set the admin password on the server. Prefer an environment variable:

```txt
CRYPTOVAULT_ADMIN_PASSWORD_HASH
```

Generate the hash locally or in a terminal with:

```bash
php -r "echo password_hash('your-new-admin-password', PASSWORD_DEFAULT), PHP_EOL;"
```

As a fallback, paste the generated hash into `ADMIN_PASSWORD_HASH` in `public/api/config.php` before upload.

Some cPanel hosts prefix database names, for example:

```php
const DB_NAME = 'cpaneluser_cryptovault';
const DB_USER = 'cpaneluser_walletuser';
```

## 3. Build The Upload Folder

Run:

```bash
npm.cmd run build
```

The upload-ready folder is:

```txt
dist
```

Vite copies the PHP API into:

```txt
dist/api
```

## 4. Upload With SFTP

Upload the contents of `dist` into your website root, usually:

```txt
public_html
htdocs
www
```

Upload the contents inside `dist`, not the `dist` folder itself.

Your server should contain:

```txt
index.html
assets/
api/
admin/
data/
favicon.svg
icons.svg
```

## 5. Test The API

Open this URL after upload:

```txt
https://your-domain.com/api/db.php
```

You should see only public settings/prices, with no users:

```json
{"ok":true,"db":{"users":[]}}
```

If you see `Database connection failed`, check `api/config.php` credentials and database permissions.

## 6. Test The App

1. Open your website.
2. Register or sign in.
3. Submit `Senden` or `Ueberweisung`.
4. Open admin:

```txt
https://your-domain.com/#admin
```

5. Go to `Approvals`.
6. The request should appear globally, including from other devices.
7. Go to `Online Users`. Signed-in wallet users should remain visible while their wallet page is open.

## Important Notes

- PHP must be enabled on the hosting account.
- MySQL must be available on the same hosting account or reachable from PHP.
- Static-only hosting will not work for this SQL version.
- If your host blocks `fetch('/api/db.php')`, make sure PHP files are allowed in the upload directory.
