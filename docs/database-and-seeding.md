# Database and Seeding

## Database Engine

Both `compose.dev.yml` and `compose.staging.yml` use **MariaDB 11** (`docker.io/library/mariadb:11`).

- **Development**: Exposes `127.0.0.1:3306` for local tooling and stores data in a named volume (`dev-db-data`).
- **Staging**: Exposes **no host ports** (accessible only inside the `cafe-berco-net` bridge network) and stores data in `${APP_DATA_DIR}/db`.

## Seeders

### Development (`DevelopmentSeeder`)

Seeds full dummy/demo data for local testing (roles, demo users, categories, products, menus, inventory, recipes, tables, shifts, and sample orders):

```bash
./run.sh dev seed
```

### Staging (`StagingSeeder`)

Seeds only essential system baseline data (roles, categories, tables, tax/discount defaults) and **one account per role** (`Admin`, `Staff`, `Cashier`, `Customer`):

```bash
./run.sh staging seed
```

- Passwords are read from `SEED_ADMIN_PASSWORD`, `SEED_STAFF_PASSWORD`, `SEED_CASHIER_PASSWORD`, and `SEED_CUSTOMER_PASSWORD` in `.env`.
- If any `SEED_*_PASSWORD` variable is left empty, `StagingSeeder` generates a random 16-character password and prints it once to the console.

## Backups

Create a compressed SQL dump at any time:

```bash
./run.sh staging backup
```

This writes `backup-staging-YYYYMMDD-HHMMSS.sql.gz` in the project root.
