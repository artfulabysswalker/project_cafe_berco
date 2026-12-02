#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

usage() {
    cat <<'EOF'
Usage: ./run.sh <env> <command>

Environments:
  dev       Local development (compose.dev.yml)
  staging   Staging deployment (compose.staging.yml)

Commands:
  up        Start containers in detached mode
  down      Stop and remove containers
  build     Build or rebuild container images
  restart   Restart containers
  logs      Follow container logs
  status    Show container status
  migrate   Run database migrations
  seed      Run environment-specific seeder (DevelopmentSeeder / StagingSeeder)
  backup    Dump MariaDB database to a timestamped .sql.gz file
  composer  Run Composer inside the app container (e.g. ./run.sh dev composer install)
  artisan   Run Artisan inside the app container (e.g. ./run.sh dev artisan key:generate)
  npm       Run NPM inside the app container (e.g. ./run.sh dev npm run build)
  test      Run PHPUnit/Pest tests inside the app container
  shell     Open an interactive shell inside the app container
EOF
    exit 1
}

[ $# -lt 2 ] && usage

ENV="$1"
CMD="$2"
shift 2

case "$ENV" in
    dev)
        COMPOSE_FILE="compose.dev.yml"
        SEEDER_CLASS="DevelopmentSeeder"
        ;;
    staging)
        COMPOSE_FILE="compose.staging.yml"
        SEEDER_CLASS="StagingSeeder"
        ;;
    *)
        echo "Error: Unknown environment '$ENV'." >&2
        usage
        ;;
esac

if [ ! -f ".env" ]; then
    echo "Error: .env file not found. Copy .env.example or .env.staging.example to .env first." >&2
    exit 1
fi

DC="docker compose -f ${COMPOSE_FILE}"

case "$CMD" in
    up)
        $DC up -d
        ;;
    down)
        $DC down
        ;;
    build)
        $DC build --pull
        ;;
    restart)
        $DC restart
        ;;
    logs)
        $DC logs -f
        ;;
    status)
        $DC ps
        ;;
    migrate)
        $DC exec app php artisan migrate --force
        ;;
    seed)
        $DC exec app php artisan db:seed --class="$SEEDER_CLASS" --force
        ;;
    backup)
        TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
        BACKUP_FILE="backup-${ENV}-${TIMESTAMP}.sql.gz"
        $DC exec -T db sh -c 'exec mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' | gzip > "$BACKUP_FILE"
        echo "Database backup saved to ${BACKUP_FILE}"
        ;;
    composer)
        $DC exec app composer "$@"
        ;;
    artisan)
        $DC exec app php artisan "$@"
        ;;
    npm)
        $DC exec app npm "$@"
        ;;
    test)
        $DC exec app php artisan test "$@"
        ;;
    shell)
        $DC exec app sh
        ;;
    *)
        echo "Error: Unknown command '$CMD'." >&2
        usage
        ;;
esac
