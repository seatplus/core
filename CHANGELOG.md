# Changelog

## Before you install 5.4.0

- **Old backups are removed.** After each successful backup, `seatplus.sh` now removes the backups in `backups/` that are
  older than 90 days, also in existing installations. To keep all of them, set `BACKUP_KEEP_DAYS=0` in `.env` before you
  update. Copies on other servers are never removed.
- **Fill in the privacy page after the update.** Every instance now has a public page `/privacy`. Until you enter your name
  and contact details in the settings, it says that there are none.
- **Check the permissions of your own plugins.** A plugin now registers with one class and names its permissions there, see
  `docs/plugins.md`. Merging them into the config key `web.permissions` has no effect any more. Permissions that are already in
  the database stay granted.

## [5.4.0](https://github.com/seatplus/core/compare/5.3.1...5.4.0) (2027-01-02)


### Features

* **deploy:** remove backups after 90 days by default ([#434](https://github.com/seatplus/core/issues/434)) ([ba2335c](https://github.com/seatplus/core/commit/ba2335c176efe2369f0388a1da93e1ed4ff53d8b))
* **deploy:** remove old backups ([#429](https://github.com/seatplus/core/issues/429)) ([cea5039](https://github.com/seatplus/core/commit/cea5039e7f780e1e9938f6c122b60c2c98013727))
* **web:** add a command that erases the data of a user ([#431](https://github.com/seatplus/core/issues/431)) ([4077bdd](https://github.com/seatplus/core/commit/4077bddb9bde7cad8bfc0277a53447fc428b165d))
* **web:** add a page with legal notices ([#432](https://github.com/seatplus/core/issues/432)) ([be17882](https://github.com/seatplus/core/commit/be1788239394d21005abd7c7dc42c13d1b92145c))
* **web:** add a privacy page ([#430](https://github.com/seatplus/core/issues/430)) ([b6babec](https://github.com/seatplus/core/commit/b6babecadeb91c9a93716055f264a6deaf7b21e3))
* **web:** group the permissions of a control group ([#439](https://github.com/seatplus/core/issues/439)) ([715fe9b](https://github.com/seatplus/core/commit/715fe9b710b3e2318ef7afba2d2a514f156d9982))
* **web:** let plugins offer jobs for the schedules ([#440](https://github.com/seatplus/core/issues/440)) ([715fe9b](https://github.com/seatplus/core/commit/715fe9b710b3e2318ef7afba2d2a514f156d9982))
* **web:** let plugins register with a plugin class ([#438](https://github.com/seatplus/core/issues/438)) ([715fe9b](https://github.com/seatplus/core/commit/715fe9b710b3e2318ef7afba2d2a514f156d9982))


### Bug Fixes

* **auth:** hide the character owner hash from the browser ([88dc1c1](https://github.com/seatplus/core/commit/88dc1c14c5a648ac48d00d1bbe0813f88ef57cb0))
* **eveapi:** keep all schedules running when one is broken ([#441](https://github.com/seatplus/core/issues/441)) ([715fe9b](https://github.com/seatplus/core/commit/715fe9b710b3e2318ef7afba2d2a514f156d9982))
* **web:** load the alliances of the review inbox ([#436](https://github.com/seatplus/core/issues/436)) ([715fe9b](https://github.com/seatplus/core/commit/715fe9b710b3e2318ef7afba2d2a514f156d9982))
* **web:** serve the Inter font from Seatplus instead of rsms.me ([88dc1c1](https://github.com/seatplus/core/commit/88dc1c14c5a648ac48d00d1bbe0813f88ef57cb0))

## [5.3.1](https://github.com/seatplus/core/compare/5.3.0...5.3.1) (2026-12-31)


### Bug Fixes

* **docker:** remove compiler headers and exim from the image ([#425](https://github.com/seatplus/core/issues/425)) ([39a2d3f](https://github.com/seatplus/core/commit/39a2d3f1d966ce8de7e3e48ec4263f5eb4c52258))

## [5.3.0](https://github.com/seatplus/core/compare/5.2.3...5.3.0) (2026-12-31)


### Features

* **eveapi:** import the static data right after the installation ([#417](https://github.com/seatplus/core/issues/417)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** add a German translation of the whole interface ([#420](https://github.com/seatplus/core/issues/420)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** add the theme foundation with status colours and a colour guard ([#408](https://github.com/seatplus/core/issues/408)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** convert access groups, settings and onboarding to the theme ([#412](https://github.com/seatplus/core/issues/412)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** convert corporation, recruitment and employment pages to the theme ([#411](https://github.com/seatplus/core/issues/411)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** convert the dashboard and character pages to the theme ([#410](https://github.com/seatplus/core/issues/410)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** convert the shared components to the theme ([#409](https://github.com/seatplus/core/issues/409)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** let users choose between light, dark and system ([#413](https://github.com/seatplus/core/issues/413)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** move the asset filters into a slide-over on phones ([#420](https://github.com/seatplus/core/issues/420)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** show a contract as issuer, assignee and one block of details ([#420](https://github.com/seatplus/core/issues/420)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** show the age of the static data and import it from the settings ([#419](https://github.com/seatplus/core/issues/419)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))


### Bug Fixes

* **web:** close gaps in mails, recruitment and impersonation ([#406](https://github.com/seatplus/core/issues/406)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))
* **web:** stack cards on phones and confirm a cleared cache ([#407](https://github.com/seatplus/core/issues/407)) ([c3a1329](https://github.com/seatplus/core/commit/c3a1329daf3ccdefc9e4dc7214d4c82484b4f6be))

## [5.2.3](https://github.com/seatplus/core/compare/5.2.2...5.2.3) (2026-12-30)


### Bug Fixes

* **deps:** update inertia-laravel so that texts cannot blank a page ([#403](https://github.com/seatplus/core/issues/403)) ([2667017](https://github.com/seatplus/core/commit/2667017e270da5189698418b96687e767b008a58))
* **web:** answer 404 when a schedule is already deleted ([#401](https://github.com/seatplus/core/issues/401)) ([2667017](https://github.com/seatplus/core/commit/2667017e270da5189698418b96687e767b008a58))
* **web:** keep the status of an entry in the update sidebar when it is clicked again ([#400](https://github.com/seatplus/core/issues/400)) ([2667017](https://github.com/seatplus/core/commit/2667017e270da5189698418b96687e767b008a58))


### Performance Improvements

* **web:** load the wallet, contract and inspection lists after the page ([#399](https://github.com/seatplus/core/issues/399)) ([2667017](https://github.com/seatplus/core/commit/2667017e270da5189698418b96687e767b008a58))

## [5.2.2](https://github.com/seatplus/core/compare/5.2.1...5.2.2) (2026-12-30)


### Bug Fixes

* **web:** list the included and the requested items of a contract ([#391](https://github.com/seatplus/core/issues/391)) ([80d9302](https://github.com/seatplus/core/commit/80d93026045a1cfce1c8ed5049bd58788c0a595b))
* **web:** open containers and contracts while inspecting a character ([#390](https://github.com/seatplus/core/issues/390)) ([80d9302](https://github.com/seatplus/core/commit/80d93026045a1cfce1c8ed5049bd58788c0a595b))

## [5.2.1](https://github.com/seatplus/core/compare/5.2.0...5.2.1) (2026-12-29)


### Bug Fixes

* correct the names of settings and the update schedule ([#380](https://github.com/seatplus/core/issues/380)) ([78295d0](https://github.com/seatplus/core/commit/78295d0c94915ecde360e3d781891d37947bd55d))
* **web:** accept name suggestions for unknown structures ([#381](https://github.com/seatplus/core/issues/381)) ([78295d0](https://github.com/seatplus/core/commit/78295d0c94915ecde360e3d781891d37947bd55d))
* **web:** offer only selectable characters ([#379](https://github.com/seatplus/core/issues/379)) ([78295d0](https://github.com/seatplus/core/commit/78295d0c94915ecde360e3d781891d37947bd55d))
* **web:** show the assets of the inspected characters ([#382](https://github.com/seatplus/core/issues/382)) ([78295d0](https://github.com/seatplus/core/commit/78295d0c94915ecde360e3d781891d37947bd55d))
* **web:** show the corporation as issuer of its contracts ([#378](https://github.com/seatplus/core/issues/378)) ([78295d0](https://github.com/seatplus/core/commit/78295d0c94915ecde360e3d781891d37947bd55d))

## [5.2.0](https://github.com/seatplus/core/compare/5.2.0-rc.7...5.2.0) (2026-12-29)


### Bug Fixes

* release 5.2 as stable ([ce08109](https://github.com/seatplus/core/commit/ce0810993c84764dad9d1474ce1093a5dd58002d))

## [5.2.0-rc.7](https://github.com/seatplus/core/compare/5.2.0-rc.6...5.2.0-rc.7) (2026-12-28)


### Bug Fixes

* **eveapi:** finish batches with assets by queueing the hydrate jobs ([#359](https://github.com/seatplus/core/issues/359)) ([34c1476](https://github.com/seatplus/core/commit/34c1476594a7f6dcdc8ac91ddfe8085d7cf86863))

## [5.2.0-rc.6](https://github.com/seatplus/core/compare/5.2.0-rc.5...5.2.0-rc.6) (2026-12-28)


### Features

* **auth:** sync only the roles of the user who logs in ([#350](https://github.com/seatplus/core/issues/350)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))
* **eveapi:** cache ESI responses once their job is done ([#351](https://github.com/seatplus/core/issues/351)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))


### Bug Fixes

* **eveapi:** finish batches whose jobs are also queued elsewhere ([#352](https://github.com/seatplus/core/issues/352)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))
* **eveapi:** import new wallet transactions and write large responses in blocks ([#347](https://github.com/seatplus/core/issues/347)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))
* **eveapi:** spread character updates evenly and keep a worker free for urgent jobs ([#349](https://github.com/seatplus/core/issues/349)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))
* **eveapi:** start the deadline of a job when it first runs ([#353](https://github.com/seatplus/core/issues/353)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))
* **web:** keep the asset search within its filters and match any entry of a watchlist ([#348](https://github.com/seatplus/core/issues/348)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))


### Performance Improvements

* **eveapi:** index assets by character and root location ([#348](https://github.com/seatplus/core/issues/348)) ([392d70e](https://github.com/seatplus/core/commit/392d70e945d47caeb32b614885b92cbb98a655f7))

## [5.2.0-rc.5](https://github.com/seatplus/core/compare/5.2.0-rc.4...5.2.0-rc.5) (2026-12-28)


### Features

* **deploy:** update compose.yaml and seatplus.sh together with the image ([1742983](https://github.com/seatplus/core/commit/174298310190945d4f5350490efe60e0051a9f8e))

## [5.2.0-rc.4](https://github.com/seatplus/core/compare/5.2.0-rc.3...5.2.0-rc.4) (2026-12-27)


### Bug Fixes

* **eveapi:** show the real error of a failed ESI job ([831b718](https://github.com/seatplus/core/commit/831b718c5eb712b0b607f2e4ec76e5d2373e3929))
* **eveapi:** store the wallet balance of characters ([831b718](https://github.com/seatplus/core/commit/831b718c5eb712b0b607f2e4ec76e5d2373e3929))

## [5.2.0-rc.3](https://github.com/seatplus/core/compare/5.2.0-rc.2...5.2.0-rc.3) (2026-12-27)


### Features

* **web:** show a placeholder card for a newly added character ([1d6c604](https://github.com/seatplus/core/commit/1d6c60432281a47b7e74cf32dff13e90ab5c2a07))


### Bug Fixes

* **deploy:** say when a backup needs the APP_KEY ([1d6c604](https://github.com/seatplus/core/commit/1d6c60432281a47b7e74cf32dff13e90ab5c2a07))
* **eveapi:** update new characters whose corporation is not known yet ([1d6c604](https://github.com/seatplus/core/commit/1d6c60432281a47b7e74cf32dff13e90ab5c2a07))

## [5.2.0-rc.2](https://github.com/seatplus/core/compare/5.2.0-rc.1...5.2.0-rc.2) (2026-12-27)


### Bug Fixes

* **auth:** apply one rule to all permission gates ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **deploy:** show the address to open and explain a port that is in use ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **eveapi:** open Horizon for the permission queue.manager ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **web:** dispatch jobs from the validated input ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **web:** map character permissions to their relations ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **web:** offer the permissions of all modules in control groups ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **web:** show only members of the corporation in the observation ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))
* **web:** show the corporation wallets entry to everyone who may open the page ([df63302](https://github.com/seatplus/core/commit/df63302c40695bc10cda448e9933ca5851a88be0))

## [5.2.0-rc.1](https://github.com/seatplus/core/compare/5.1.1...5.2.0-rc.1) (2026-12-27)


### ⚠ BREAKING CHANGES

* **auth:** handle deleted characters when their affiliation changes
* **eveapi:** keep one batch update per character
* **auth:** let a character belong to exactly one user
* replace the historical migrations with a 5.2 baseline per module
* **eveapi:** keep access tokens in the cache and scopes in the database

### Features

* add seatplus:upgrade, readiness and liveness ([a44fbf0](https://github.com/seatplus/core/commit/a44fbf04449cca5144017373bb01b252d2572a2b))
* add seatplus:upgrade, readiness and the installation version ([ccf2e46](https://github.com/seatplus/core/commit/ccf2e4670ed7334ab514f3b82e34c86567b36224))
* **auth:** handle deleted characters when their affiliation changes ([b61401a](https://github.com/seatplus/core/commit/b61401a5f49b7f4840fdbda98b51ebb0df422535))
* **auth:** let a character belong to exactly one user ([71e3503](https://github.com/seatplus/core/commit/71e3503df150023eb14b2724e2f386422c097f56))
* **auth:** store SSO grants through the refresh token grant service ([39c7f18](https://github.com/seatplus/core/commit/39c7f185a4d6197996e7d63678a8df3e2ddadedc))
* configure the trusted proxies with TRUSTED_PROXIES ([07187e6](https://github.com/seatplus/core/commit/07187e6b422244e32b671352bd7c6839fc948b0b))
* **deploy:** add seatplus.sh for install, update, backup and restore ([b70f86c](https://github.com/seatplus/core/commit/b70f86c5249550990b7975e75e7ce0575d901b87))
* **deploy:** add the Compose stack ([76db198](https://github.com/seatplus/core/commit/76db1982efddc7a6c6584d5ff3c38f1b940d0a1a))
* **deploy:** Compose stack, seatplus.sh and installation guide ([dc6cb5c](https://github.com/seatplus/core/commit/dc6cb5c066ae00c5ee5e95506cece2683fe57b5f))
* **docker:** add the production image ([59d448f](https://github.com/seatplus/core/commit/59d448f58abce7e6a88a32cc0dd026b4b26cbdca))
* **docker:** production image with one entrypoint per role ([e315198](https://github.com/seatplus/core/commit/e315198db3b13c7160045315c09a451721729a61))
* **docker:** run seatplus:upgrade in the migrate role and check /up ([297e14f](https://github.com/seatplus/core/commit/297e14fb8c58660908b4020c2c441e5e6a4af37e))
* **eveapi:** filter character roles in queries ([30e2785](https://github.com/seatplus/core/commit/30e2785ecd6d1a3855177c6fa762e0a8f107a690))
* **eveapi:** keep access tokens in the cache and scopes in the database ([375d2a9](https://github.com/seatplus/core/commit/375d2a9fa6ea0620d8f506e821f808f5ce798d10))
* **eveapi:** keep one batch update per character ([8a108fd](https://github.com/seatplus/core/commit/8a108fdf1933c6f8287d7777f0793e6c19ef39bb))
* **eveapi:** let esi-client write to a Laravel log channel ([1f00402](https://github.com/seatplus/core/commit/1f00402365d8e1116d38517d5f6eeaaf9bc6b26b))
* **eveapi:** take the version from the VERSION file of the image ([fcc851d](https://github.com/seatplus/core/commit/fcc851dc9ee1dbbf9992203f42835af74f000a01))
* replace the historical migrations with a 5.2 baseline per module ([20c0c93](https://github.com/seatplus/core/commit/20c0c93a61012f4e7c8e5b3a8a19bc95c8ad30e4))
* reset the permission cache in seatplus:upgrade ([71738ef](https://github.com/seatplus/core/commit/71738efd63387deeb1256e7ad0cb88bdb4e4e19a))
* **web:** add the sidebar registration and the plugin reader ([966c940](https://github.com/seatplus/core/commit/966c9401d16d335517bd73cd3c7b54a545fe27cc))
* **web:** plugin contracts for pages, sidebar and metadata ([b6bd3fd](https://github.com/seatplus/core/commit/b6bd3fd178d6f7016c08c1873947a07365a6ddec))
* **web:** resolve Inertia pages of installed plugins ([49e6f97](https://github.com/seatplus/core/commit/49e6f97497c4fa7d0498dfa30cdae92b51fae25d))
* **web:** show the version on the server settings page ([aca8c0b](https://github.com/seatplus/core/commit/aca8c0b4850df4f1556bed7d0580802aac42b178))
* **web:** use the access token provider and cache only the search character id ([5b972f3](https://github.com/seatplus/core/commit/5b972f376d98d13a65add3d1a49edfcc5299b85c))


### Bug Fixes

* answer /up/live from cached routes ([f195972](https://github.com/seatplus/core/commit/f195972f3515ff00ea6453f1129f491fb51a3a41))
* **auth:** give an account a new main character when the old one is transferred ([04e7b8c](https://github.com/seatplus/core/commit/04e7b8c9952e7545965edbf73f338cca49c62394))
* **auth:** give an account a new main character when the old one is transferred ([a9152e9](https://github.com/seatplus/core/commit/a9152e9ed7fa24a99a5f52f25db606c7acbac17c))
* **auth:** keep the character of a parallel login after a transfer ([3007eea](https://github.com/seatplus/core/commit/3007eeaf2f30bee6858834650a5df9ebaa8f9d99))
* **auth:** lock the whole account while a deleted character is moved ([a122f03](https://github.com/seatplus/core/commit/a122f0333074fce6b993c84b0171b47c2e65336c))
* **auth:** repeat a login that deadlocks when two users swap characters ([6df8dea](https://github.com/seatplus/core/commit/6df8dea016b2db825bc78669a449ddeca2950a14))
* change existing tables in new migrations ([21cc46d](https://github.com/seatplus/core/commit/21cc46d96f062a450f436bef3be8e67ac068f853))
* change existing tables in new migrations ([85a04cc](https://github.com/seatplus/core/commit/85a04cc83eb23871693cf8eaf6311817a79f990e))
* compare the version of nightlies in production readiness ([d50d204](https://github.com/seatplus/core/commit/d50d204a3b510eeeae288f2ea03258a17f66a869))
* **config:** fall back to the shared redis cache store ([09baf37](https://github.com/seatplus/core/commit/09baf370f6a5ed38239d1c35fe159143ea5bd15a))
* **deps:** update the npm packages with open advisories ([121c7bf](https://github.com/seatplus/core/commit/121c7bf43577fa2d1d4deb88d343a7ce7d6e343c))
* **deps:** update the npm packages with open advisories ([250d639](https://github.com/seatplus/core/commit/250d639363c37e09dcc599719228b19ca9ad5a10))
* **docker:** close the gaps found in review ([2cc7086](https://github.com/seatplus/core/commit/2cc708646aa5f66579c67a6a73117df69724bd25))
* **eveapi:** add the contact and contract indexes in a new migration ([067e409](https://github.com/seatplus/core/commit/067e4093932b95808d3fc5554ff55956b513d67f))
* **eveapi:** add the contact and contract indexes in a new migration ([b2de776](https://github.com/seatplus/core/commit/b2de776285c0cc86989bd66dc75d93c7a04c5ce1))
* **eveapi:** ask another pilot after ESI refused a structure lookup ([9faa87c](https://github.com/seatplus/core/commit/9faa87c0fbface704479d4b04ef04ba85696f1a5))
* **eveapi:** ask another pilot after ESI refused a structure lookup ([30af82b](https://github.com/seatplus/core/commit/30af82b6aab7e9b56fe1e309b1612dfbc9c67cc3))
* **eveapi:** ask untried directors who may read structures ([efc8b90](https://github.com/seatplus/core/commit/efc8b90c65f2e994fa2d6f02509947e93f20d58c))
* **eveapi:** ask untried directors who may read structures ([b2932eb](https://github.com/seatplus/core/commit/b2932eb8b1ebad3547293e84b925fe21c2117995))
* **eveapi:** clear only cache data and isolate Redis per worktree ([6cafd7f](https://github.com/seatplus/core/commit/6cafd7f85c0dee00e8f24a08df3d759dfa4e95d6))
* **eveapi:** clear only cache data in seatplus:cache:clear ([0c5f7c7](https://github.com/seatplus/core/commit/0c5f7c74a253da9324c216316924d0b19b88c714))
* **eveapi:** let maintenance jobs survive a pruned batch ([344413f](https://github.com/seatplus/core/commit/344413f33b3e9b687e09c35a68b23e413f0815f6))
* **eveapi:** make seatplus:cache:clear a full reset again ([631ef57](https://github.com/seatplus/core/commit/631ef573036855481e8e4809ce6b92167ade9885))
* **eveapi:** make seatplus:cache:clear a full reset again ([91e1045](https://github.com/seatplus/core/commit/91e104510ae3322bed1365fc4d239a4daf608b3d))
* **eveapi:** never return an ignored party of a contract as structure token ([a7dbe1f](https://github.com/seatplus/core/commit/a7dbe1f03dfa003829e5e4d95c63594b78635043))
* **eveapi:** read the schedules table only when the scheduler is used ([496f166](https://github.com/seatplus/core/commit/496f1663fa5da4c7840e9381d65a998e3a3f4de4))
* **eveapi:** refuse the reset when a Redis connection has no own prefix ([93813a0](https://github.com/seatplus/core/commit/93813a08e64a7f738eb4695cf3051eb1a065eef2))
* **eveapi:** release blocked characters after one hour and keep their batch ([f567f75](https://github.com/seatplus/core/commit/f567f759ce12ae19e9e0c31838792cd101c74739))
* **eveapi:** release characters behind dead job batches ([f87f1d3](https://github.com/seatplus/core/commit/f87f1d33e6fd6c84954169ea184fb4ef422c9658))
* **eveapi:** release characters behind dead job batches ([667a464](https://github.com/seatplus/core/commit/667a46490caccda83f0f751c73c996d351e9d745))
* **eveapi:** release characters whose batch was never dispatched ([4d4961f](https://github.com/seatplus/core/commit/4d4961f182088342626ba7f7d3fec78c7c61eeb4))
* **eveapi:** report refresh problems to the caller of a sync job ([4e33a53](https://github.com/seatplus/core/commit/4e33a5368fb59dadb80ef4dbaf4ea4d016059c51))
* **eveapi:** stop serving access tokens that esi-client refuses ([fff63a0](https://github.com/seatplus/core/commit/fff63a0ccfb99b723404affaa995935ddaab2834))
* **orca:** rebuild the package manifest after composer install ([684e01c](https://github.com/seatplus/core/commit/684e01c94273be9b8baa2a23069ae6eacbd2b69b))
* resolve the review findings on the plugin contracts ([e277ff8](https://github.com/seatplus/core/commit/e277ff8f90fa3bdffba57b4b0ea0c3b405fc933f))
* **web:** answer id lookups with a handled error when ESI fails ([91602fd](https://github.com/seatplus/core/commit/91602fd9af04b09f6b7e7e5943f7cf63258b4b24))
* **web:** keep toasts clear of the stop impersonation button ([c4a0ef3](https://github.com/seatplus/core/commit/c4a0ef39b857a3cf3d277b732bfe15d58a939834))
* **web:** refuse to withdraw an application a recruiter reacted to ([0cf80f5](https://github.com/seatplus/core/commit/0cf80f53d6ce4aaa0005c7cb7729d4635f350600))
* **web:** refuse to withdraw an application a recruiter reacted to ([e18c674](https://github.com/seatplus/core/commit/e18c674085f62c135e6e574b0cdef1e617b7653e))


### Performance Improvements

* **eveapi:** find corporation tokens and corporations with one query ([e928e62](https://github.com/seatplus/core/commit/e928e62b1e7e935bc9891df66abb31bbd3128ddf))
* **eveapi:** index contract items by contract and contact labels by contact ([49db885](https://github.com/seatplus/core/commit/49db8858ddefb05e0ee9fb7826224cb08bceb61b))
* **eveapi:** index contract items by contract and contact labels by contact ([1ecd18b](https://github.com/seatplus/core/commit/1ecd18bc4b7822f3c3a91e3ea2ff284866f250a3))
* filter scopes and roles in queries ([f9c86c0](https://github.com/seatplus/core/commit/f9c86c0c89d0830db850d8f885274f5b1c1ad224))
* **web:** filter dispatchable corporations by role in the query ([e4bb8d0](https://github.com/seatplus/core/commit/e4bb8d089c469a18d21ab3243fa62c005dd6d306))


### Documentation

* start the changelog of the monorepo ([2074993](https://github.com/seatplus/core/commit/20749931bf613991feaf93c519d849f268b37265))

## 5.1 and earlier

Seatplus consisted of separate packages. Their notes are in the releases of
[core](https://github.com/seatplus/core/releases), [web](https://github.com/seatplus/web/releases),
[auth](https://github.com/seatplus/auth/releases) and [eveapi](https://github.com/seatplus/eveapi/releases).
