# Installation

You need:

- a Linux server with [Docker Engine](https://docs.docker.com/engine/install/) 25 and Docker Compose v2.29, or newer,
- a domain that points to the server,
- an application from <https://developers.eveonline.com> with the callback URL
  `https://seatplus.example.com/auth/eve/callback`. Replace `seatplus.example.com` with your domain.

## Install

1. Download the files into a new directory:

   ```bash
   mkdir seatplus && cd seatplus
   release=https://github.com/seatplus/core/releases/latest/download
   for file in compose.yaml seatplus.sh; do curl -fsSLO "$release/$file"; done
   curl -fsSL -o .env.example "$release/env.example"
   chmod 755 seatplus.sh
   ```

2. Create `.env` with new secrets:

   ```bash
   ./seatplus.sh install
   ```

3. Copy `APP_KEY` from `.env` to a safe place **outside the server**. `APP_KEY` encrypts the EVE tokens. If you lose the
   key, every user has to log in again with every character.

4. Fill in `APP_URL`, `EVE_CLIENT_ID` and `EVE_CLIENT_SECRET` in `.env`, and choose a [reverse proxy](#reverse-proxy).

5. Start Seatplus:

   ```bash
   ./seatplus.sh install
   ```

6. Open `APP_URL`, log in with your EVE character, and make yourself the administrator:

   ```bash
   docker compose exec web php artisan seatplus:assign:superuser "Your Character Name"
   ```

   Enter your `user_id` from the list and confirm.

If a step fails, run `./seatplus.sh doctor` to see the problems and their solutions.

After a later change in `.env`, run `docker compose up -d --wait`.

## Reverse proxy

Seatplus needs a reverse proxy for HTTPS. Choose one of two options and change these lines in `.env`.

**Option 1: You have no proxy.** The included Caddy handles HTTPS and the certificate. Ports 80 and 443 must be reachable from the internet.

```bash
COMPOSE_PROFILES=proxy
TRUSTED_PROXIES=private_ranges
```

**Option 2: You have your own proxy.** Forward your domain to port 8080 of this server.

```bash
HTTP_BIND=0.0.0.0
TRUSTED_PROXIES=private_ranges
```

Your proxy must send the `X-Forwarded-*` headers. Block port 8080 from the internet in a firewall outside this server, because Docker bypasses `ufw`.

## Update

```bash
./seatplus.sh update
```

`update` creates a backup, waits up to 15 minutes for running jobs, and installs the new version. If the database upgrade
fails, the old version keeps running. In that case, or if the new version does not start, follow the steps that `update`
prints.

`SEATPLUS_IMAGE` in `.env` selects the version: `:5` follows every 5.x release, and `:5.2.0` stays on 5.2.0.

You can also update the whole stack with Dockhand or with `docker compose pull && docker compose up -d`. Neither
creates a backup or updates `compose.yaml` and `seatplus.sh`. If the database upgrade fails, Seatplus stays down until
you set the old version in `SEATPLUS_IMAGE` and run `docker compose up -d`.

`update` also replaces `compose.yaml` and `seatplus.sh` with the files of the new version. It never changes `.env`. Put
your own settings for Compose into `compose.override.yaml`, which stays as it is. If you changed `compose.yaml` itself,
`update` keeps your file and saves the new one as `compose.yaml.new`.

## Backup and restore

```bash
./seatplus.sh backup
./seatplus.sh restore backups/20270101T120000Z-5.2.0
```

`backup` writes the database, `compose.yaml` and `seatplus.sh` to `backups/`. Copy the backups to another server. A
backup does not contain `APP_KEY`, and the EVE tokens in the backup are useless without the key.

Every backup contains the whole database; there are no partial or incremental backups. `update` creates one each time.
`BACKUP_KEEP_DAYS` in `.env` sets how long they stay: after each successful backup, `seatplus.sh` removes the backups in
`backups/` that are older. New installations start with 90 days. Without the setting, for example in an installation from
before this setting existed, all backups stay until you remove them. Copies on other servers are never removed.

`restore` replaces the whole database after you confirm. On a new server, first do steps 1 to 4 with your copy of
`APP_KEY`.

## Privacy

Player data in Seatplus is personal data under the GDPR if it can be linked to a person, even without a real name. You run
the instance, so you are responsible for it, not the Seatplus project.

1. Open **Server Settings → Privacy** as a superuser and enter your name and a contact.
2. Check the suggested additional text and replace the parts in brackets. Nobody sees it before you save.

Everyone can read the result at `/privacy`, and the login page links to it. The page describes what Seatplus stores. It does
not make your instance compliant by itself.

**Member tracking** shows what directors already see in the game. In Seatplus, users with the permission
`view member tracking` see it too, so you decide who else gets access.

**Requests for access.** The GDPR normally gives you one month to answer.

1. Check who asks: let the person log in with the character, or write to the character in the game.
2. Collect the data from the pages of the character and from the database. Seatplus has no export.
3. Remove the data of other players, such as the senders of mails.

**Requests for erasure.** First check who asks, as above. Then run:

```bash
docker compose exec web php artisan seatplus:user:erase
```

1. Search the user by the name of a character, and select what you want to erase. Nothing is selected at the start. Data
   that you still need, for example for an investigation or a legal claim, can be a reason to refuse. Decide this before
   you confirm.
2. The command pauses the queues, waits up to 16 minutes for running jobs, erases the data and resumes the queues.
3. Tell the player what you erased, what stays and why. The summary of the command lists both.
4. The player can revoke the access at [CCP](https://developers.eveonline.com/authorized-apps). A new login imports the data
   again.

These data always stay: mails and contracts that others also have, public data of the characters, killmails, wallets and
member tracking of corporations, and server logs. Names that the user suggested for locations and comments that the user
wrote as a recruiter also stay, but no longer show who wrote them.

Backups contain the erased data until you remove them, see `BACKUP_KEEP_DAYS`. Write down whose data you erased, because you
must erase it again after a `restore`.

**Plugins** can store more data. Describe them in the additional text, and erase their data separately.

## Nightlies

A nightly cannot use the database of a release, and needs its own directory, domain and EVE application. In step 1, use
`mkdir seatplus-nightly && cd seatplus-nightly`. Replace step 2 with:

```bash
COMPOSE_PROJECT_NAME=seatplus-nightly ./seatplus.sh install
```

Then set in the new `.env`:

```bash
SEATPLUS_IMAGE=ghcr.io/seatplus/seatplus:nightly
HTTP_PORT=8081
```

Only one installation per server can use the included Caddy.

## Reset a stuck installation

```bash
docker compose exec web php artisan seatplus:cache:clear
```

The command removes all caches, sessions, waiting jobs and Horizon statistics. The database with
characters, roles and tokens stays.
