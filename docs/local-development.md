# Local Development Guide

This guide explains how to run **Cafe Berco** locally using Docker Compose V2 (`compose.dev.yml`).

- **Linux / macOS**: Use the `./run.sh dev ...` helper script.
- **Windows (PowerShell)**: Use `docker compose -f compose.dev.yml ...` directly (no Bash/WSL required).

## Prerequisites

- Docker Engine / Docker Desktop with Docker Compose V2 (`docker compose version`)
- Git

> **No local PHP, Composer, or Node.js required.** All application commands (`composer`, `artisan`, `npm`, `test`) run inside the `dev` container.

## Quick Start

### 1. Create your local `.env` file

- **Linux / macOS**:
  ```bash
  cp .env.example .env
  ```
- **Windows (PowerShell)**:
  ```powershell
  Copy-Item .env.example .env
  ```

Update the database variables in `.env` to match `compose.dev.yml`:

```ini
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=cafe_berco_dev
DB_USERNAME=cafe_dev
DB_PASSWORD=dev_password
```

### 2. Build and start the containers

- **Linux / macOS**:
  ```bash
  chmod +x run.sh
  ./run.sh dev build
  ./run.sh dev up
  ```
- **Windows (PowerShell)**:
  ```powershell
  docker compose -f compose.dev.yml build --pull
  docker compose -f compose.dev.yml up -d
  ```

### 3. Generate `APP_KEY` (first run)

Since `.env` is excluded from the image and injected via `env_file`, generate the key with `--show`, paste the `base64:...` value into `APP_KEY=` in your host `.env`, and recreate the container:

- **Linux / macOS**:
  ```bash
  ./run.sh dev artisan key:generate --show
  # Paste into APP_KEY= in .env, then:
  ./run.sh dev up
  ```
- **Windows (PowerShell)**:
  ```powershell
  docker compose -f compose.dev.yml exec app php artisan key:generate --show
  # Paste into APP_KEY= in .env, then:
  docker compose -f compose.dev.yml up -d
  ```

### 4. Run migrations and seed dummy data (`DevelopmentSeeder`)

- **Linux / macOS**:
  ```bash
  ./run.sh dev migrate
  ./run.sh dev seed
  ```
- **Windows (PowerShell)**:
  ```powershell
  docker compose -f compose.dev.yml exec app php artisan migrate --force
  docker compose -f compose.dev.yml exec app php artisan db:seed --class=DevelopmentSeeder --force
  ```

### 5. Access the application

- **Web App**: `http://127.0.0.1:8080`
- **Healthcheck**: `http://127.0.0.1:8080/up`
- **MariaDB** (for local GUI tools): `127.0.0.1:3306`

## Frontend Assets (Vite)

- **Build once** for local testing:
  - **Linux / macOS**:
    ```bash
    ./run.sh dev npm install
    ./run.sh dev npm run build
    ```
  - **Windows (PowerShell)**:
    ```powershell
    docker compose -f compose.dev.yml exec app npm install
    docker compose -f compose.dev.yml exec app npm run build
    ```

- **Hot reload (Windows PowerShell without WSL)**:
  ```powershell
  docker compose -f compose.dev.yml up --watch
  ```
  *(Note: `up --watch` syncs changes made while it is running; if you edited files while stopped, pass `--build` once.)*

  For automatic browser reload (CSS/JS/Blade/PHP) via Vite (`vite.config.js` is pre-configured with `hmr.host: 'localhost'` and `refresh: true`), run in a second terminal:
  ```powershell
  docker compose -f compose.dev.yml exec app npx vite --host 0.0.0.0
  ```
- **Manual rebuild**:
  - **Linux / macOS**: `./run.sh dev build && ./run.sh dev up`
  - **Windows (PowerShell)**: `docker compose -f compose.dev.yml up -d --build`

## Common Workflows

| Task | Linux / macOS | Windows (PowerShell) |
| :--- | :--- | :--- |
| Hot reload (watch) | `docker compose -f compose.dev.yml up --watch` | `docker compose -f compose.dev.yml up --watch` |
| View logs | `./run.sh dev logs` | `docker compose -f compose.dev.yml logs -f` |
| Run tests | `./run.sh dev test` | `docker compose -f compose.dev.yml exec app php artisan test` |
| Open shell | `./run.sh dev shell` | `docker compose -f compose.dev.yml exec app sh` |
| Reset & re-seed DB | `./run.sh dev artisan migrate:fresh --seed --seeder=DevelopmentSeeder` | `docker compose -f compose.dev.yml exec app php artisan migrate:fresh --seed --seeder=DevelopmentSeeder` |
| Stop containers | `./run.sh dev down` | `docker compose -f compose.dev.yml down` |
| Stop & wipe volumes | `docker compose -f compose.dev.yml down -v` | `docker compose -f compose.dev.yml down -v` |

## Troubleshooting

- **Port `8080` or `3306` already in use**: Override `APP_PORT` or `DB_FORWARD_PORT` in `.env` (e.g., `APP_PORT=8081`, `DB_FORWARD_PORT=3307`).
- **Uploaded images not showing**: Ensure the storage symlink exists:
  - **Linux / macOS**: `./run.sh dev artisan storage:link`
  - **Windows (PowerShell)**: `docker compose -f compose.dev.yml exec app php artisan storage:link`
- **`tempnam(): file created in the system's temporary directory` (500 error)**: Fix ownership on the `dev-storage` volume:
  ```powershell
  docker compose -f compose.dev.yml exec app chown -R www-data:www-data /var/www/html/storage
  ```
- **Xendit payment testing locally**: Set `XENDIT_SECRET_KEY` and `XENDIT_PUBLIC_KEY` in `.env`, recreate the `app` container (`docker compose -f compose.dev.yml up -d --force-recreate app`), and verify at `http://127.0.0.1:8080/xendit/test`. Both `XenditPaymentController::success()` and `OrderController::receipt()` automatically sync invoice status from Xendit even without a public webhook tunnel. If Xendit's Test Mode QRIS simulator stalls in `PENDING`, you can simulate a `PAID` webhook locally:
  ```powershell
  curl.exe -X POST http://127.0.0.1:8080/xendit/payment/callback -H "Content-Type: application/json" -d '{"external_id":"ORDER-1-test","id":"<INVOICE_ID>","status":"PAID"}'
  ```
