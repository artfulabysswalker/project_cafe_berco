# Deployment Guide

This guide covers deploying **Cafe Berco** using Docker Compose V2 (`compose.dev.yml` for local development and `compose.staging.yml` for staging).

## Directory Layout (Staging Node)

Follow the standard host directory layout:

- `/opt/apps/cafe-berco` — Application repository and Compose files
- `/opt/app-data/cafe-berco/storage` — Persistent Laravel storage (uploads, QR codes, logs)
- `/opt/app-data/cafe-berco/db` — Persistent MariaDB 11 data directory

## Prerequisites

- Docker Engine with Docker Compose V2 (`docker compose version`)
- WireGuard VPN tunnel active between the gateway node and the application node
- Persistent data directories created on the host:

```bash
sudo mkdir -p /opt/app-data/cafe-berco/storage /opt/app-data/cafe-berco/db
```

## Staging Deployment Steps

1. **Clone the repository** into `/opt/apps/cafe-berco` and switch to the `staging` branch:

   ```bash
   git clone <REPOSITORY_URL> /opt/apps/cafe-berco
   cd /opt/apps/cafe-berco
   git checkout staging
   ```

2. **Configure environment variables**:

   ```bash
   cp .env.staging.example .env
   ```

   Edit `.env` and set `APP_URL`, `QR_CODE_BASE_URL`, `TRUSTED_PROXIES`, `APP_BIND_IP`, `APP_PORT`, database credentials, and Midtrans keys. Generate `APP_KEY` after starting the container (or locally with `php artisan key:generate --show`).

3. **Build and start the stack**:

   ```bash
   chmod +x run.sh
   ./run.sh staging build
   ./run.sh staging up
   ```

4. **Run migrations and initial staging seed**:

   ```bash
   ./run.sh staging migrate
   ./run.sh staging seed
   ```

5. **Verify health**:

   ```bash
   ./run.sh staging status
   curl -fsS http://<NODE_VPN_IP>:<APP_PORT>/up
   ```

## Security Hardening & Patching

- **PHP & PHP-FPM**: Staging builds apply `docker/php-security.ini` (`expose_php=Off`, `display_errors=Off`, `allow_url_include=Off`, `cgi.fix_pathinfo=0`, strict session cookies) and `docker/php-fpm-security.conf` (disables `exec`, `shell_exec`, `system`, `proc_open`, `popen`, `passthru`, `show_source` for web requests while leaving `php artisan` CLI unaffected).
- **Container Isolation**: `compose.staging.yml` drops all Linux capabilities (`cap_drop: [ALL]`) with minimal `cap_add` (`CHOWN`, `DAC_OVERRIDE`, `SETGID`, `SETUID`, `NET_BIND_SERVICE` for `app`), sets `no-new-privileges:true`, and enforces `pids_limit: 256`.
- **QR Code Generation**: `QrCodeRenderer` uses pure-PHP `GDLibRenderer` (`ext-gd`) so table QR PNGs generate without `exec()` or ImageMagick.
- **CVE Patching**: `./run.sh staging build` passes `--pull` so every rebuild fetches the latest patched `php:8.3-fpm-alpine` and `node:24-alpine` base images (with `npm@latest`).

## Local Development

For full local setup instructions, see [local-development.md](./local-development.md).

```bash
cp .env.example .env
./run.sh dev build
./run.sh dev up
./run.sh dev migrate
./run.sh dev seed
```

The development app is bound to `127.0.0.1:8080` and MariaDB to `127.0.0.1:3306`.
