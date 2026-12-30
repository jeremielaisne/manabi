# Manabi – Installation Guide

## 1. Overview

This guide explains how to install and run Manabi in a local development environment using the reference Docker Compose configuration at the repository root. That configuration uses SQLite.

## 2. Requirements

Make sure the following tools are installed:

- Git
- Docker Desktop
- Docker Compose
- Make (optional)

The root `compose.yaml` uses an external Docker network named `proxy` for Traefik. That network must already exist before starting the services. The Compose files under `app/` define a separate PostgreSQL setup and are not used by the commands in this guide.

## 3. Clone the Repository

Clone the GitHub repository:

```bash
git clone https://github.com/jeremielaisne/manabi.git
```

Run all commands below from the repository root, the `manabi/` directory created by the clone:

```bash
cd manabi
```

## 4. Environment Configuration

Symfony's environment files are in `app/`. The committed `app/.env` contains project defaults. Only create a local override when you need one:

```bash
cp app/.env app/.env.local
```

Run this command from the repository root. Keep local overrides and credentials out of Git. The root Compose configuration explicitly sets `APP_ENV` and `DATABASE_URL` for the PHP container; those Compose values take precedence over values loaded from Symfony environment files.

## 5. Build and Start Docker

The root `compose.yaml` is the reference configuration. Keep the working directory at the repository root and pass it explicitly with `-f`:

```bash
docker compose -f compose.yaml build
docker compose -f compose.yaml up -d
docker compose -f compose.yaml ps
```

Alternatively, the Makefile is located at `app/Makefile`, not at the repository root. From the repository root, pass its path with `-f`:

```bash
make -f app/Makefile build
make -f app/Makefile up
make -f app/Makefile ps
```

Do not change into `app/` before running these Makefile targets: Docker Compose resolves `compose.yaml` from the current working directory, and `app/compose.yaml` is the separate PostgreSQL configuration.

## 6. Install Dependencies

Start the PHP container first, then install the locked Composer dependencies. Run this from the repository root:

```bash
docker compose -f compose.yaml exec php composer install --no-interaction
```

The PHP container's working directory is `/app`, so Composer reads `app/composer.json` and `app/composer.lock` there. The equivalent Makefile target is `install`, which builds the image, starts the containers, and runs `composer install`:

```bash
make -f app/Makefile install
```

Do not use the `composer` Makefile target to install dependencies; it runs Composer without arguments and displays Composer's help.

## 7. Database Setup

The root Compose configuration points the application to SQLite. With the PHP container running, execute the database creation and migrations from the repository root:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:database:create --if-not-exists
docker compose -f compose.yaml exec php php bin/console doctrine:migrations:migrate --no-interaction
```

The equivalent Makefile target is:

```bash
make -f app/Makefile install-sql
```

Validate the Doctrine mapping and schema from the repository root:

```bash
docker compose -f compose.yaml exec php php bin/console doctrine:schema:validate
```

## 8. Access the Application

Once the containers are running, access Manabi at:

```text
https://manabi-local
```

This address depends on the local Traefik configuration and the external `proxy` network. The PHP container also publishes port `8081` on the host.

If the application is not accessible, check the container logs from the repository root:

```bash
docker compose -f compose.yaml logs
```

Or use the Makefile target from the repository root:

```bash
make -f app/Makefile logs
```

## 9. Useful Commands

Run these commands from the repository root. Makefile commands must include `-f app/Makefile` because there is no Makefile at the root.

| Command | Description |
|---|---|
| `make -f app/Makefile help` | Display available Makefile targets |
| `make -f app/Makefile build` | Build the PHP image |
| `make -f app/Makefile up` | Start the root Compose services |
| `make -f app/Makefile down` | Stop the root Compose services |
| `make -f app/Makefile restart` | Restart the root Compose services |
| `make -f app/Makefile install` | Build, start containers, and install Composer dependencies |
| `make -f app/Makefile install-sql` | Create the SQLite database and run migrations |
| `make -f app/Makefile terminal` | Open a shell in the PHP container |
| `make -f app/Makefile logs` | Display Docker logs |
| `make -f app/Makefile ps` | Show container status |
| `make -f app/Makefile console` | Open Symfony Console |
| `make -f app/Makefile migration` | Generate a database migration |
| `make -f app/Makefile migrate` | Apply database migrations |
| `make -f app/Makefile cache-clear` | Clear the Symfony cache |
| `make -f app/Makefile lint` | Check the Symfony container and Twig templates |
| `docker compose -f compose.yaml exec php composer install` | Install Composer dependencies in the PHP container |

The Makefile's `fixtures` target can purge existing database contents. Do not run it unless that data reset is intended.

## 10. Troubleshooting

### The Compose project cannot find the `proxy` network

The root `compose.yaml` expects an external network named `proxy`, usually created by the local Traefik setup. Start or configure that proxy network before starting Manabi.

### Containers are not running

From the repository root, check their status:

```bash
docker compose -f compose.yaml ps
```

Restart the environment:

```bash
make -f app/Makefile restart
```

### Application cache issues

Clear the Symfony cache:

```bash
make -f app/Makefile cache-clear
```

### Database schema is not synchronized

Generate a migration for review, then apply it only after checking the generated changes:

```bash
make -f app/Makefile migration
make -f app/Makefile migrate
```

### Port already in use

The root Compose configuration publishes port `8081`. Check whether another application is using that port before starting the container.

## 11. Stopping the Application

From the repository root, stop the containers:

```bash
make -f app/Makefile down
```

This stops the application container without removing the named Composer cache volume.
