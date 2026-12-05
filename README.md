# LabRes — Laboratory Equipment and Room Reservation System

A web system for booking faculty laboratory rooms and equipment: availability checks, approval
workflow, equipment hand-over, maintenance and usage reports. Built on Drupal 11 with custom modules.

Educational project (University of Latvia qualification paper practice), not for production use.

## Stack

| Part | Version |
|---|---|
| Drupal | 11.4 (`drupal/recommended-project`) |
| Drush | 13 |
| PHP | 8.5 |
| MariaDB | 11.8 |
| Nginx | 1.31 |
| Mail catcher | Mailpit |
| Containers | [docker4drupal](https://github.com/wodby/docker4drupal) 6.2.18, Traefik v3 |

## Requirements

- Windows with **WSL 2** and an **Ubuntu** distribution
- **Docker Desktop**, with *Settings → Resources → WSL integration* enabled for Ubuntu
- Optional: `make` for the shortcuts (`sudo apt install -y make`)

Keep the project inside the WSL filesystem (e.g. `~/projects`), not on `C:` — Drupal reads
thousands of files per request and the Windows mount is several times slower.

## Setup

Run everything in the Ubuntu terminal.

**1. Clone and start the containers**

```bash
mkdir -p ~/projects && cd ~/projects
git clone <repository-url> labres && cd labres
docker compose up -d
```

**2. Install PHP dependencies** (Drupal core, contrib modules, Drush)

```bash
docker compose exec php composer install
```

**3. Create `settings.php`** (not in Git: it holds database credentials)

```bash
cp web/sites/default/default.settings.php web/sites/default/settings.php
cat >> web/sites/default/settings.php <<'EOF'

$settings['config_sync_directory'] = '../config/sync';
$settings['trusted_host_patterns'] = ['\.docker\.localhost$', '^localhost$'];
if (file_exists($app_root . '/' . $site_path . '/settings.local.php')) {
  include $app_root . '/' . $site_path . '/settings.local.php';
}
EOF
cp web/sites/example.settings.local.php web/sites/default/settings.local.php
```

`settings.local.php` holds development overrides (disabled caches, verbose errors).

**4. Install the site from the committed configuration**

```bash
docker compose exec php vendor/bin/drush site:install --existing-config \
  --db-url=mysql://drupal:drupal@mariadb/drupal -y
```

**5. Log in**

```bash
docker compose exec php vendor/bin/drush uli --uri=http://labres.docker.localhost:8000
```

Open the printed one-time link in Chrome or Edge.

## Addresses

| What | URL |
|---|---|
| Site | http://labres.docker.localhost:8000 |
| Mailpit (all outgoing mail) | http://mailpit.labres.docker.localhost:8000 |

Browsers resolve `*.docker.localhost` to `127.0.0.1` on their own; command-line tools on Windows
may not.

## Everyday commands

| Task | Command |
|---|---|
| start / stop containers | `docker compose up -d` / `docker compose stop` |
| clear caches | `docker compose exec php vendor/bin/drush cr` |
| one-time admin login | `docker compose exec php vendor/bin/drush uli --uri=http://labres.docker.localhost:8000` |
| export config after UI changes | `docker compose exec php vendor/bin/drush cex -y` |
| import config after pulling | `docker compose exec php vendor/bin/drush cim -y` |
| shell in the php container | `docker compose exec php sh` |
| container logs | `docker compose logs -f php` |

With `make` installed: `make up`, `make stop`, `make shell`, `make drush cr`, `make help`.

## Project layout

```
config/sync/          exported site configuration (single source of truth)
web/modules/custom/   custom modules (the system's own code)
web/themes/custom/    custom theme
compose.yml, .env     container stack and its settings
composer.json/.lock   PHP dependencies
```

Composer-managed code (`vendor/`, `web/core/`, `web/modules/contrib/`), `settings*.php` and
uploaded files are not in Git.

## Configuration workflow

Every change made in the Drupal UI lives only in the database until exported:

1. change settings in the UI
2. `drush cex -y` — writes YAML files to `config/sync/`
3. commit those files together with the related code

After pulling someone else's changes, run `drush cim -y` to apply them.

## Troubleshooting

| Problem | Fix |
|---|---|
| `mkdir(): Permission denied` warnings | php-fpm must run as `wodby` (uid 1000): check `PHP_FPM_USER` / `PHP_FPM_GROUP` in `compose.yml`, then `docker compose up -d php` |
| site URL does not open | use Chrome/Edge; check `docker compose ps` shows all containers up |
| port 8000 is busy | change `PROJECT_PORT` in `.env`, then `docker compose up -d` |
| database lost after restart | data lives in the `mariadb-data` volume — only `docker compose down -v` deletes it |
