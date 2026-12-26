# Changelog

## Before you install 5.2

Seatplus 5.2 is the first supported 5.x release.

- **It needs a new installation with an empty database.** There is no upgrade from 4.x, 5.0 or 5.1.
- **It runs only on PostgreSQL.** MySQL and MariaDB are not supported. The Compose stack contains PostgreSQL 17.
- **Keep a copy of `APP_KEY` outside the server.** The key encrypts the EVE tokens in the database. Without it no backup
  can bring them back, and every user has to log in again.
- **Set `TRUSTED_PROXIES` if you use a reverse proxy.** Seatplus ignores the forwarded headers of any other address. For
  a proxy on the same server, including the Caddy of the Compose stack, the value is `private_ranges`.
- **Update with `./seatplus.sh update`.** If the database upgrade fails, the old version keeps running. After a plain
  `docker compose up -d`, Seatplus would be down in that case.

## 5.1 and earlier

Seatplus consisted of separate packages. Their notes are in the releases of
[core](https://github.com/seatplus/core/releases), [web](https://github.com/seatplus/web/releases),
[auth](https://github.com/seatplus/auth/releases) and [eveapi](https://github.com/seatplus/eveapi/releases).
