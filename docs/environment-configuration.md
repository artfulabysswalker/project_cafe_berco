# Environment Configuration

## Templates

- **Development**: `.env.example`
- **Staging**: `.env.staging.example`

Never commit `.env` files containing real credentials, API keys, or infrastructure IPs.

## Key Staging Variables

| Variable | Description | Example |
| :--- | :--- | :--- |
| `APP_ENV` | Application environment | `staging` |
| `APP_DEBUG` | Disable debug output in staging | `false` |
| `APP_URL` | Public HTTPS URL | `https://staging.example.com` |
| `QR_CODE_BASE_URL` | Base URL embedded in table QR codes | `https://staging.example.com` |
| `TRUSTED_PROXIES` | Gateway proxy IP/CIDR for `X-Forwarded-*` headers | `10.x.x.x/32` |
| `APP_BIND_IP` | Host VPN interface IP for container port binding | `10.x.x.x` |
| `APP_PORT` | Host port mapped to container port `80` | `8085` |
| `APP_DATA_DIR` | Host path for persistent volumes | `/opt/app-data/cafe-berco` |
| `DB_DATABASE` | MariaDB database name | `cafe_berco_staging` |
| `DB_USERNAME` | MariaDB application user | `cafe_berco_app` |
| `DB_PASSWORD` | MariaDB application password (required) | — |
| `MARIADB_ROOT_PASSWORD` | MariaDB root password (required) | — |
| `SEED_ADMIN_PASSWORD` | Optional password for staging `Admin` account | — |
| `SEED_STAFF_PASSWORD` | Optional password for staging `Staff` account | — |
| `SEED_CASHIER_PASSWORD` | Optional password for staging `Cashier` account | — |
| `SEED_CUSTOMER_PASSWORD` | Optional password for staging `Customer` account | — |

## Trusted Proxies

`bootstrap/app.php` reads `TRUSTED_PROXIES` and configures Laravel's `trustProxies` middleware. This ensures HTTPS scheme detection, Livewire signed URLs, and client IP forwarding work correctly behind Cloudflare and Traefik.

## Payment Gateways (Midtrans & Xendit)

| Variable | Description |
| :--- | :--- |
| `MIDTRANS_SERVER_KEY` | Midtrans server key (leave placeholder if using Xendit) |
| `MIDTRANS_CLIENT_KEY` | Midtrans client key |
| `XENDIT_SECRET_KEY` | Xendit secret key (`xnd_development_...` or `xnd_production_...`) |
| `XENDIT_PUBLIC_KEY` | Xendit public key |
| `XENDIT_CALLBACK_TOKEN` | Xendit webhook verification token (`x-callback-token` header) |
| `XENDIT_MODE` | `development` (Test Mode) or `production` (Live Mode) |

- **Automatic Fallback**: `GET /order/{order}/qris` in `routes/web.php` checks if `MIDTRANS_SERVER_KEY` is configured; if not, it automatically falls back to Xendit (`xendit.payment.redirect`).
- **Xendit Webhook (Staging/Prod)**: Register `https://<your-domain>/xendit/payment/callback` under **Settings → Developers → Webhooks (Invoice Paid)** in the Xendit Dashboard, and set `XENDIT_CALLBACK_TOKEN` in `.env` so incoming callbacks are verified with `hash_equals()`.
- **Diagnostic Route**: `GET /xendit/test` is restricted to `local` and `testing` environments (`404` in `staging`/`production`).

## Access Control (`require.table`)

Customer ordering routes (`/menu`, `/cart`, `/checkout`, `/order`, `/xendit/payment/*`) are protected by `RequireTableSession` (`require.table`):
- Visitors must either scan a valid table QR/URL token (`/qrcode/scan/{token}`, which sets `order_table_token` in the session) or be logged in as a non-guest user (`Admin`, `Staff`, `Cashier`, or `Customer`).
- Direct guest access without a table token redirects to `home` with a flash notice banner.
- Webhook endpoints (`/xendit/payment/callback`, `/webhooks/midtrans`) remain outside `require.table`.
