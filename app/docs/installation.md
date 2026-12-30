# Manabi – Installation Guide

## 1. Overview

This guide explains how to install and run Manabi in a local development environment.

The application uses Docker to provide a consistent development environment.

## 2. Requirements

Make sure the following tools are installed:

- Git
- Docker Desktop
- Docker Compose
- Make (optional, recommended)

## 3. Clone the Repository

Clone the GitHub repository:

```bash
git clone https://github.com/jeremielaisne/manabi.git
```

Navigate to the project directory:

```bash
cd manabi
```

## 4. Environment Configuration

Symfony uses environment variables to configure the application.

The main configuration is defined in the `.env` file.

### Local Environment Variables

Create a `.env.local` file if you need to override local settings:

```bash
cp .env .env.local
```

Adjust the values according to your local environment.

**Important:**

- Never commit `.env.local`.
- Never commit API keys, passwords, or other sensitive credentials.
- Keep production secrets outside the repository.
- Do not reuse development secrets in production.

## 5. Build and Start Docker

Build the Docker images:

```bash
make build
```

Start the containers:

```bash
make up
```

Alternatively, use Docker Compose directly:

```bash
docker compose up -d --build
```

Check the container status:

```bash
make ps
```

## 6. Install Dependencies

Install PHP dependencies using Composer:

```bash
make composer
```

To install dependencies directly:

```bash
docker compose exec php composer install
```

## 7. Database Setup

Manabi currently uses SQLite.

Initialize the database and execute pending migrations:

```bash
make install-sql
```

Alternatively:

```bash
docker compose exec php php bin/console doctrine:database:create --if-not-exists
docker compose exec php php bin/console doctrine:migrations:migrate
```

Validate the database schema:

```bash
docker compose exec php php bin/console doctrine:schema:validate
```

## 8. Access the Application

Once the containers are running, access Manabi at:

```text
https://manabi-local
```

The local domain depends on the Docker and Traefik configuration.

If the application is not accessible, check the container logs:

```bash
make logs
```

## 9. Useful Commands

The project includes a Makefile to simplify common development operations.

| Command | Description |
|---|---|
| `make help` | Display available commands |
| `make build` | Build Docker images |
| `make up` | Start containers |
| `make down` | Stop containers |
| `make restart` | Restart containers |
| `make install` | Build, start containers and install Composer dependencies |
| `make install-sql` | Initialize the database and run migrations |
| `make terminal` | Open a shell inside the PHP container |
| `make logs` | Display Docker logs |
| `make ps` | Display container status |
| `make console` | Run Symfony Console |
| `make migration` | Generate a database migration |
| `make migrate` | Apply database migrations |
| `make cache-clear` | Clear the Symfony cache |
| `make lint` | Run basic application checks |

## 10. Troubleshooting

### Containers are not running

Check their status:

```bash
docker compose ps
```

Restart the environment:

```bash
make restart
```

### Application cache issues

Clear the Symfony cache:

```bash
make cache-clear
```

### Database schema is not synchronized

Generate a migration:

```bash
make migration
```

Apply the migration:

```bash
make migrate
```

### Port already in use

Check whether another application is using the configured port.

Stop the conflicting application or update the Docker port configuration.

## 11. Stopping the Application

Stop the containers:

```bash
make down
```

This stops the application containers without removing the persistent database volume.