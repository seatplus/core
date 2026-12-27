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

A reverse proxy receives the visitors from the internet over HTTPS and passes their requests on to Seatplus. Seatplus
needs one because it has no HTTPS itself and listens only on the server it runs on, at `127.0.0.1:8080`.

Find your situation and change these lines in `.env`:

| Your situation | Lines in `.env` | What else to do |
|---|---|---|
| [No proxy yet](#no-proxy-yet) | `APP_URL=https://seatplus.example.com`<br>`TRUSTED_PROXIES=private_ranges`<br>`COMPOSE_PROFILES=proxy` | Keep ports 80 and 443 free and reachable from the internet. |
| [Proxy installed on this server](#proxy-installed-on-this-server): nginx, Apache, Caddy | `APP_URL=https://seatplus.example.com`<br>`TRUSTED_PROXIES=private_ranges` | Forward your domain to `127.0.0.1:8080`. |
| [Proxy in Docker on this server](#proxy-in-docker-on-this-server): Traefik | `APP_URL=https://seatplus.example.com`<br>`TRUSTED_PROXIES=private_ranges`<br>`HTTP_PORT=8081` if 8080 is taken | Follow the steps below: stop an old Seatplus, create `compose.override.yaml`, update Traefik. |
| [Proxy on another machine](#proxy-on-another-machine) or LXC: Traefik, nginx | `APP_URL=https://seatplus.example.com`<br>`HTTP_BIND=10.0.0.5` (the Seatplus machine)<br>`HTTP_PORT=8080`<br>`TRUSTED_PROXIES=10.0.0.2` (the proxy) | Add a file to Traefik, or forward to `10.0.0.5:8080`. |
| [Trying it out without HTTPS](#trying-it-out-without-https) | `APP_URL=http://localhost:8080` | Use a callback URL with `http://localhost:8080`. |

Leave the other lines as they are. `TRUSTED_PROXIES` names the proxies that Seatplus believes when they report the
visitor's address and that the visitor uses HTTPS; without it, Seatplus creates `http` links, and browsers block the
styles and scripts of the page.

For a new installation, then continue with step 5 of [Install](#install). If Seatplus already runs, apply the change with
`docker compose up -d --wait`. `./seatplus.sh doctor` finds mistakes in `.env`, but does not check a proxy of your own.

### No proxy yet

Seatplus brings Caddy, which gets a certificate for the domain in `APP_URL` by itself:

```bash
APP_URL=https://seatplus.example.com
TRUSTED_PROXIES=private_ranges
COMPOSE_PROFILES=proxy
```

### Proxy installed on this server

```bash
APP_URL=https://seatplus.example.com
TRUSTED_PROXIES=private_ranges
```

The proxy needs a certificate for the domain and has to forward to `127.0.0.1:8080`. If another program uses port 8080, set
`HTTP_PORT` to a free port and use that port here too.

nginx, inside the `server` block with your certificate:

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;
    proxy_set_header X-Forwarded-Proto $scheme;
}
```

Apache with the modules `proxy`, `proxy_http` and `headers`, inside the `VirtualHost` with your certificate:

```apache
ProxyPreserveHost On
RequestHeader unset X-Forwarded-For
RequestHeader unset X-Forwarded-Host
RequestHeader set X-Forwarded-Proto https
ProxyPass / http://127.0.0.1:8080/
ProxyPassReverse / http://127.0.0.1:8080/
```

Caddy, which sets the headers and gets the certificate itself:

```caddyfile
seatplus.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

### Proxy in Docker on this server

A proxy in a container cannot reach `127.0.0.1:8080`. It has to share a Docker network with Seatplus instead. This example
is for Traefik and uses the names of the old Seatplus `base-app`.

1. If the old Seatplus still runs, stop it before you start the new one: run `docker compose down` in its directory. Its data
   stays there in `_volumes`; the new Seatplus starts with an empty database. Do not run the command there again later,
   because both have the same project name and it would stop the new Seatplus.

2. Set in `.env`. `HTTP_PORT=8081` is needed next to the Traefik of the `base-app`, which uses port 8080 for its dashboard;
   otherwise the start fails with `port is already allocated`. If 8080 is free on your server, leave `HTTP_PORT` as it is.

   ```bash
   APP_URL=https://seatplus.example.com
   TRUSTED_PROXIES=private_ranges
   HTTP_PORT=8081
   ```

3. Create `compose.override.yaml` next to `compose.yaml`, with your domain:

   ```yaml
   # compose.override.yaml
   services:
     web:
       networks: [traefik]
       labels:
         - traefik.enable=true
         - traefik.docker.network=traefik
         - traefik.http.routers.seatplus.rule=Host(`seatplus.example.com`)
         - traefik.http.routers.seatplus.entrypoints=websecure
         - traefik.http.routers.seatplus.tls.certresolver=myresolver
         - traefik.http.services.seatplus.loadbalancer.server.port=8080
   networks:
     traefik:
       external: true
   ```

   If your Traefik was set up differently, replace the names of its Docker network (`traefik`, three times), its HTTPS entry
   point (`websecure`) and its certificate resolver (`myresolver`). The port in the last label stays 8080, whatever
   `HTTP_PORT` says.

4. Use Traefik v2.11 or newer with Docker Engine 29; `docker version` shows yours. The `base-app` has v2.9, which
   reports `client version 1.24 is too old` there. Set `image: "traefik:v2.11"` in its `traefik/docker-compose.yml` and
   run in that directory:

   ```bash
   docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
   ```

5. For a new installation, start Seatplus with `./seatplus.sh install`. It ends with
   `Seatplus listens on 127.0.0.1:8081`. That is its address on this server; visitors use your domain.

If the browser shows `404 page not found`, Traefik does not know Seatplus: check the domain and the network name in
`compose.override.yaml`. If it warns about the certificate, read `docker logs traefik`.

For another proxy in Docker, such as Nginx Proxy Manager, leave out `labels`, use the name of its network, and forward to
`http://seatplus-web-1:8080`. It must set the header `X-Forwarded-Proto`.

Docker Compose and every command of `seatplus.sh` read `compose.override.yaml` automatically. It is not one of the release
files, so it stays when you update them.

### Proxy on another machine

This is the setup for a proxy on another server, virtual machine or LXC container. In the example, Seatplus runs on
`10.0.0.5` and the proxy on `10.0.0.2`. Set in `.env` on the Seatplus machine:

```bash
APP_URL=https://seatplus.example.com
HTTP_BIND=10.0.0.5
HTTP_PORT=8080
TRUSTED_PROXIES=10.0.0.2
```

Docker passes on the address of the proxy unchanged, so its IP address is enough and `private_ranges` is not needed.

Traefik cannot see the containers of another machine, so labels and `compose.override.yaml` have no effect here. Create a
file `seatplus.yaml` in the directory of its file provider instead:

```yaml
# seatplus.yaml
http:
  routers:
    seatplus:
      rule: Host(`seatplus.example.com`)
      entryPoints: [websecure]
      service: seatplus
      tls:
        certResolver: myresolver
  services:
    seatplus:
      loadBalancer:
        servers:
          - url: http://10.0.0.5:8080
        healthCheck:
          path: /up
          interval: 10s
          timeout: 5s
```

If your Traefik has no file provider yet, add `--providers.file.directory=/etc/traefik/dynamic` to its command. If it runs in
Docker, also mount the directory with the volume `./dynamic:/etc/traefik/dynamic:ro`, and put the file into `./dynamic`.

Replace `websecure` and `myresolver` with the names of your HTTPS entry point and certificate resolver. The health check
makes Traefik answer 503 while Seatplus is not ready, for example when its database does not match its version.

nginx, Apache and Caddy are configured as in [Proxy installed on this server](#proxy-installed-on-this-server), with
`10.0.0.5:8080` instead of `127.0.0.1:8080`.

Use private addresses, because the connection between the machines is not encrypted, and let a firewall admit only the
proxy to port 8080. It has to be a firewall outside the Seatplus machine, such as that of your router, hypervisor or
hosting provider: Docker opens published ports past `ufw`, so a `ufw deny` rule does not protect the port.

### Trying it out without HTTPS

```bash
APP_URL=http://localhost:8080
```

Enter `http://localhost:8080/auth/eve/callback` as the callback URL of your EVE application. Seatplus then works only in a
browser on the same computer. If it runs on a server, run this on your own computer first and keep the connection open:

```bash
ssh -L 8080:127.0.0.1:8080 you@your-server
```

If another program uses port 8080, set `HTTP_PORT` to a free port and use that port in all these places.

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
