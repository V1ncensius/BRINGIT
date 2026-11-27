# BRINGIT deployment (Docker Compose)

This stack builds the React frontend and PHP API, initializes MySQL on a new volume, applies tracked migrations, schedules match reminders, and writes daily compressed database backups. It is configured for Midtrans Sandbox only.

## Requirements

- A Linux server with Docker Engine and the Docker Compose plugin.
- A domain whose DNS A/AAAA records point to the server for public HTTPS, with inbound TCP ports 80 and 443 allowed.
- An SMTP account for verification and password-reset messages.
- The Midtrans Sandbox Server Key supplied through the deployment secret environment.

The included Caddy edge profile obtains HTTPS certificates automatically when the public domain and ports are configured. Do not expose the loopback-only port 8080 directly to the internet.

## First deployment

Quick path: on a fresh Ubuntu/Debian VPS, clone the repository and run `sudo bash deploy/setup.sh`. The script installs Docker if needed, opens ports 80/443 in ufw, asks for the domain, SMTP and Midtrans Sandbox key, generates the database and JWT secrets on the server, starts the stack, waits for the API health check, and optionally creates the first administrator. The manual steps below do the same thing.

From the repository root:

    cp deploy/.env.example deploy/.env

Edit deploy/.env. Set DOMAIN, CORS_ORIGIN, and FRONTEND_URL to the same HTTPS domain. Replace the database and JWT placeholders with unique random values. Put the Sandbox Server Key and SMTP credentials in a protected secret store or deployment environment; never commit deploy/.env.

Start the stack:

    docker compose -f deploy/compose.yaml --profile edge up -d --build
    docker compose -f deploy/compose.yaml ps
    docker compose -f deploy/compose.yaml logs --tail=100 api migrate scheduler edge

Open https://your-domain. The API health endpoint is https://your-domain/api/health. Migrations run before the API starts. The initial database/schema.sql is imported only when MySQL initializes a brand-new data volume.

Create the first administrator using a strong, unique password. Run this once from a protected shell on the server:

    docker compose -f deploy/compose.yaml exec -e ADMIN_EMAIL=admin@your-domain.example -e ADMIN_NAME="BRINGIT Admin" -e ADMIN_PASSWORD="strong-password-at-least-16-chars" api php bin/create_admin.php

Do not run development seed scripts on this database. They contain demo credentials and sample accounts.

## Existing database

Back up the database before upgrading. If the current database already has migrations 001 through 005 applied manually and has no schema_migrations table, run the backend CLI baseline command once before starting the updated API:

    docker compose -f deploy/compose.yaml run --rm migrate php bin/migrate.php --baseline=005
    docker compose -f deploy/compose.yaml run --rm migrate php bin/migrate.php

Do not use the baseline command on a new or partially migrated database. The command verifies core tables and the Midtrans payment column, but the operator remains responsible for confirming the existing schema revision.

## Operations

- Daily backups: the backup service takes a compressed MySQL dump at startup and every 24 hours; it retains 14 days by default. Set BACKUP_RETENTION_DAYS as needed. Backups use the bringit_backups Docker volume. Copy backups off the server and encrypt the storage to protect against host failure and unauthorized access.
- Match reminders: the scheduler service checks hourly and creates an idempotent in-app reminder for each team one day before a scheduled match.
- Health/restart: Docker health checks cover MySQL and the API. Services restart unless stopped. This does not provide a 99% uptime guarantee; use host monitoring and a tested recovery plan.
- Logs: inspect docker compose logs for a service. Avoid including secrets or personal data in support reports.
- Updates: take a backup, review SQL changes, rebuild with up -d --build, then check service health and logs. Migration checksums prevent editing an already-applied migration silently.
- Restore: stop the API and scheduler, decompress a selected dump, and import it into the bringit database using a protected MySQL client. Verify the restored database before restarting services.

## Release boundaries

This deployment can serve a demo or user-acceptance environment over HTTPS, but payment remains in Sandbox and never moves real funds. Do not change to a Production Server Key without implementing and reviewing a separate live-gateway release. Production readiness also depends on the operator's domain/DNS, SMTP credentials, secrets management, host monitoring, off-site backup, and approved privacy/retention policy.
