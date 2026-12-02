# Changelog

All notable changes on the `staging` branch are documented in this file.

## [Unreleased]

### Added
- Root `Dockerfile` with multi-stage `dev` and `staging` targets using BuildKit cache mounts and `curl` for container healthchecks.
- `compose.dev.yml` and `compose.staging.yml` following the modern Docker Compose Specification (MariaDB 11, internal-only staging DB, healthchecks, `no-new-privileges`, `develop.watch` hot reload for dev, and host volume mapping for `/opt/app-data/cafe-berco`).
- `.env.staging.example` template for staging deployments.
- `traefik/cafe-berco.yml.example` dynamic Traefik router/service template.
- `DevelopmentSeeder` (full dummy data) and `StagingSeeder` (baseline data + one secure account per role with env-configured or auto-generated passwords).
- `run.sh` CLI helper for `dev` and `staging` lifecycle management (`up`, `down`, `build`, `restart`, `logs`, `status`, `migrate`, `seed`, `backup`) and container passthroughs (`composer`, `artisan`, `npm`, `test`, `shell`) so no host PHP/Composer/Node installation is required.
- PHP & PHP-FPM security hardening (`docker/php-security.ini`, `docker/php-fpm-security.conf`) applied in the `staging` image target.
- Container capability dropping (`cap_drop: [ALL]` with minimal `cap_add`), `pids_limit: 256` in `compose.staging.yml`, and `--pull` on `run.sh build` for timely CVE base-image patching (`php:8.3-fpm-alpine`, `node:24-alpine`, and `npm@latest`).
- Deployment documentation under `docs/` (`local-development.md` with both Linux/macOS and Windows PowerShell commands, `deployment-guide.md`, `environment-configuration.md`, `traefik-reverse-proxy.md`, `database-and-seeding.md`).

### Changed
- `bootstrap/app.php`: Added configurable `trustProxies` middleware driven by `TRUSTED_PROXIES` for reverse-proxy deployments behind Traefik/Cloudflare.
- `vite.config.js`: Configured `server.host` (`0.0.0.0`) and `server.hmr.host` (`localhost`) for automatic browser reload inside Docker dev containers.
- `routes/web.php`: Added automatic Midtrans-to-Xendit fallback on `GET /order/{order}/qris` when `MIDTRANS_SERVER_KEY` is unconfigured, restricted `GET /xendit/test` to `local`/`testing` environments (`404` otherwise), fixed `is_admin` middleware alias typos to `is.admin`, and removed `local.network` from customer/QR routes for public staging testing (keeping webhooks unaffected).
- `app/Http/Middleware/RequireTableSession.php` & `resources/views/Customerviews/welcome.blade.php`: Added `require.table` middleware requiring a verified table QR session (`order_table_token`) or non-guest authenticated user on customer ordering routes, redirecting direct guest visitors to `home` with a dismissible flash notice banner.
- `app/Services/QRCode/QrCodeRenderer.php`: Switched PNG QR rendering to pure-PHP `GDLibRenderer` when `ext-gd` is loaded so QR generation works without `exec()` or ImageMagick.
- `config/services.php`: Added `xendit.callback_token` (`XENDIT_CALLBACK_TOKEN`) for webhook verification.

### Fixed
- `app/Http/Controllers/DashboardController.php`: Resolved leftover git merge conflict markers.
- `app/Http/Controllers/PlaylistController.php`: Corrected view paths from `playlists.*` to `Customerviews.playlists.*`.
- `resources/views/Customerviews/cart.blade.php` & `receipt.blade.php`: Removed stray unclosed snippets, guarded missing `order_item_toppings` table lookup, hid `#toppingModal` by default, and added a **Bayar / Ulangi Pembayaran** button for unpaid non-cash orders.
- `app/Services/XenditPaymentService.php`, `app/Http/Controllers/XenditPaymentController.php`, & `app/Http/Controllers/OrderController.php`: Added `qris` case to `getPaymentMethods()`, verified `x-callback-token` in `callback()`, fixed broken `payment.show` redirect to `order.receipt`, and added `syncInvoiceStatus()` on both `success()` redirect and `receipt()` view.
