# Installation

Seatplus runs as a set of containers. You need:

- a Linux server with [Docker Engine](https://docs.docker.com/engine/install/) 25 and Docker Compose v2.29, or newer,
- a domain name that points to the server,
- an application from <https://developers.eveonline.com> with the callback URL
  `https://seatplus.example.com/auth/eve/callback`. Use your own domain.

## Install

1. Download the files into a directory of their own:

   ```bash
   mkdir seatplus && cd seatplus
   release=https://github.com/seatplus/core/releases/latest/download
   for file in compose.yaml Caddyfile seatplus.sh; do curl -fsSLO "$release/$file"; done
   curl -fsSL -o .env.example "$release/env.example"
   chmod 755 seatplus.sh
   chmod 644 Caddyfile
   ```

   Until 5.2.0 is released there are only pre-releases, and the address above does not work. Use the address of the
   pre-release instead: `release=https://github.com/seatplus/core/releases/download/5.2.0-rc.1`.

2. Create `.env` with new secrets:

   ```bash
   ./seatplus.sh install
   ```

3. Copy the `APP_KEY` line from `.env` to a safe place **outside this server**, such as a password
   manager. See [APP_KEY](#app_key).

4. Fill in `APP_URL`, `EVE_CLIENT_ID` and `EVE_CLIENT_SECRET` in `.env`, and choose a
   [reverse proxy](#reverse-proxy).

5. Start Seatplus:

   ```bash
   ./seatplus.sh install
   ```

6. Open `APP_URL`, log in with your EVE character, and make yourself the administrator:

   ```bash
   docker compose exec web php artisan seatplus:assign:superuser "Your Character Name"
   ```

   The command lists the matching users. Enter your `user_id` and confirm.

If something does not work, `./seatplus.sh doctor` names the problem and what to do.

## Reverse proxy

Seatplus itself listens on `127.0.0.1:8080` without TLS. Choose one:

**Caddy, included.** It gets a TLS certificate for `APP_URL` by itself. Ports 80 and 443 must be free
and reachable from the internet. Set in `.env`:

```bash
TRUSTED_PROXIES=private_ranges
COMPOSE_PROFILES=proxy
```

**Your own proxy on this server.** Forward to `127.0.0.1:8080` and set in `.env`:

```bash
TRUSTED_PROXIES=private_ranges
```

The proxy must set the forwarded headers itself, for example in nginx:

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

**Your own proxy on another server.** Set `HTTP_BIND` to the address the proxy connects to, and
`TRUSTED_PROXIES` to the IP address of the proxy. Use an address of a private network: Docker opens
published ports past firewalls such as `ufw`, so a `ufw deny` rule does not protect the port.

Without `TRUSTED_PROXIES`, Seatplus ignores the forwarded headers and creates `http` links. After a
change in `.env`, run `docker compose up -d --wait`.

## Update

```bash
./seatplus.sh update --check   # is there a newer version?
./seatplus.sh update
```

`update` saves the database, downloads the image, waits for running jobs, upgrades the database and
then replaces the containers. Jobs can take up to 15 minutes; the web interface stays up meanwhile and
is interrupted only for a few seconds at the end. If the database upgrade fails, the old version keeps
running. If the new version does not become healthy, `update` prints the exact commands that bring the
old one back.

`SEATPLUS_IMAGE` in `.env` decides which versions you get: `…:5` follows every 5.x release, and
`…:5.2.0` stays on that release.

Without the script, stop the jobs and upgrade the database first:

```bash
docker compose pull && docker compose stop horizon scheduler \
  && docker compose run --rm migrate && docker compose up -d --wait
```

If `migrate` fails, `docker compose start horizon scheduler` starts the old jobs again.

A plain `docker compose pull && docker compose up -d` also works, but Compose removes the old
containers first. Seatplus is then down until running jobs have finished. If the database upgrade fails,
it stays down until you set the previous version in `SEATPLUS_IMAGE` and run
`docker compose up -d --wait`.

Tools that update single containers, such as Dockhand, must update the whole stack. If only `web` is
replaced, it becomes unhealthy: the included Caddy then answers 503, but other proxies keep forwarding
to it. `docker compose up -d --wait` repairs that.

`compose.yaml`, `Caddyfile` and `seatplus.sh` are not part of the image. If the release notes mention
them, download them again as in step 1 of the installation. Your `.env` stays as it is.

## Backup and restore

```bash
./seatplus.sh backup
```

This writes the database and its version to `backups/`. `update` does the same before it changes
anything. Copy the backups to another server and delete old ones yourself. Sessions, caches and
waiting jobs are not included; Seatplus creates them again.

A backup does not contain `APP_KEY`. Keep the key separately, because the EVE tokens in the backup are
useless without it.

```bash
./seatplus.sh restore backups/20270101T120000Z-5.2.0
```

`restore` asks before it replaces the database. It refuses a backup that is newer than the image, and
then leaves the current database as it is. A backup from an older version is upgraded.

To move to a new server, download the files as above, copy your `.env` and the backup there, and run
`restore`.

## APP_KEY

`APP_KEY` encrypts the EVE refresh tokens in the database. **If you lose it, the tokens are lost**, and
every user has to log in again with every character.

To replace the key, move the old one to `APP_PREVIOUS_KEYS` in `.env`:

```bash
APP_PREVIOUS_KEYS=base64:the-old-key
APP_KEY=base64:the-new-key
```

Create the new key with `docker compose exec web php artisan key:generate --show`, store it outside
the server too, and run `docker compose up -d --wait`. Backups from before the change need the old
key. Keep the old key in the list, because tokens stay encrypted with it until they are renewed.
Separate several old keys with commas.

## Nightlies

Nightlies and releases cannot share a database, and Seatplus refuses to switch between them. Install a
nightly in a second directory, with a project name of its own:

```bash
COMPOSE_PROJECT_NAME=seatplus-nightly ./seatplus.sh install
```

This writes the name to the new `.env`. Set there as well:

```bash
SEATPLUS_IMAGE=ghcr.io/seatplus/seatplus:nightly
HTTP_PORT=8081
```

It also needs its own `APP_URL` and EVE application. Only one installation per server can use the
included Caddy. Then continue with step 3 of the installation.

## Reset a stuck installation

```bash
docker compose exec web php artisan seatplus:cache:clear
```

This is a full reset: it removes all caches, sessions, waiting jobs, locks, batches and the Horizon
statistics. Users have to log in again, and jobs that were waiting run with their next schedule. The
database with characters, roles and tokens is not affected.
