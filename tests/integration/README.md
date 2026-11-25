# SocialMagick end-to-end tests

A PHPUnit suite that runs on your machine and drives a real, disposable Joomla site in Docker over
real HTTP. Nothing boots Joomla inside the PHPUnit process: the suite sees the site exactly as a
browser, a social network's crawler, or an attacker would. It reads the OpenGraph tags a page
carries, fetches the image `og:image` points to, and checks the database and the files on disk
for the effects (and the absence of effects) of each request.

The unit tests are separate: `phpunit` at the repository root runs `phpunit.xml` (in-process, no
Docker). This directory is the other layer.

## Requirements

- **Docker** with the Compose plugin (`docker compose`) or `docker-compose`.
- **PHPUnit on the host**, installed globally: `composer global require phpunit/phpunit`, with
  Composer's global `bin` directory (`~/.config/composer/vendor/bin`) on your `PATH`. Never as a
  project dependency.
- **Phing** on the `PATH`, to build the installable package (`phing git`). Not needed with
  `--skip-build` if `release/pkg_socialmagick-*.zip` already exists.
- The shared buildfiles checked out next to this repository (`../buildfiles`), as for any build.
- `unzip` and `getcms` from `../buildfiles` (run `composer install` there), to resolve and fetch Joomla releases.

## Quick start

```bash
# Build, provision Joomla 6.1 on PHP 8.5, run the suite, tear everything down
tests/integration/docker/run.sh

# Iterate on tests: provision once and keep the stack up…
tests/integration/docker/run.sh --keep-containers
# …then re-run PHPUnit in seconds, as often as you like
phpunit -c phpunit-integration.xml --filter InformationDisclosureTest
# …put the fixtures back if a test run left them in a strange state
php tests/integration/provision.php
# …and tear it down when you are done
tests/integration/docker/run.sh --down
```

The site is at <http://localhost:8210> (`admin` / `test`) while the stack is up.

## Remote host

The whole suite can run on another machine over SSH instead: `tests/integration/docker/run.sh --host=HOST`,
`E2E_DOCKER_HOST` (environment or `docker/.env`), or `e2e.docker.host` in your `build.properties`.
`--host=local` forces this machine. `composer test` and `phing test` reach `run.sh`, so they follow the same
settings for the end-to-end suite. Every run on the host gets its own slot (staging tree, Compose project and
ports), so any number can run at once, also from Git worktrees. The PHP error log and Joomla's logs of a
failed run come back into `tests/integration/remote-results/`. The host ports in this document apply to local
runs only; a kept remote stack prints its ports and the `ssh -L` command to reach it. The host needs PHPUnit
on its `PATH`. Details and host requirements: "Remote E2E hosts" in the sibling `buildfiles` repository's
README.

## `run.sh` options

| Option | Effect |
|---|---|
| `-j`, `--joomla=VERSION` | Joomla version to test: full (`6.1.3`), branch (`6.1`) or major (`6`). |
| `-p`, `--php=VERSION` | PHP version of the `php` container, e.g. `8.1`, `8.5`. |
| `--matrix` | Run every Joomla/PHP pair in the committed `JOOMLA_MATRIX`, then exit. |
| `-f`, `--filter=NAME` | Passed through to PHPUnit's `--filter`. |
| `--skip-build` | Do not run `phing git`; install the newest `release/pkg_socialmagick-*.zip`. |
| `--keep-containers` | Leave the stack up after the run (default: torn down). |
| `--no-tests` | Provision the site but do not run the suite (implies the stack stays up). |
| `--down` | Tear everything down (containers, volumes, web root) and exit. |
| `-- <args>` | Everything after `--` is passed to PHPUnit verbatim. |

Every run starts by scrubbing any previous stack, volumes and web root, and brings the stack down —
containers, networks and the database volume — however it ends: the suite finishing, a failed step,
or Ctrl-C. Only `--keep-containers` and `--no-tests` leave it up. After a passing run `docker/www/` is
deleted too; after a failure it is left for inspection, and the next run clears it. A previous
crashed run can never leak into the next one.

Local overrides go in `docker/.env`, which `run.sh` creates from the committed `docker/env.dist` on
first run.

## What the stack is

| Service | What it is |
|---|---|
| `db` | MySQL 8.4. Port 33321 is published so the host-side suite can seed fixtures and observe rows. |
| `php` | PHP-FPM running Joomla and its CLI, with **both** GD (FreeType) and Imagick, because the suite exercises both image renderers. It sits on an internal-only network: no internet access, so no update pings and no accidental calls to the cloud face-detection services. |
| `php-open-basedir` | The same image as `php`, plus `open_basedir` (cPanel-style). Idle unless `OpenBasedirTest` drops an `.htaccess` into the site root that routes `*.php` to it; the test removes the file again in `tearDown()`, so every other test runs on `php`. |
| `web` | Apache 2.4 proxying PHP to `php` over FastCGI (or to `php-open-basedir`, see above). Published on port 8210. |

The `php`, `php-open-basedir` and `web` images are not built here. They are the `akeeba-e2e/*` images
every Akeeba E2E stack shares, defined in the sibling `buildfiles` repository under `docker/e2e/` (see
its `README.md`): both PHP services run `akeeba-e2e/php:<PHP_VERSION>-imagick`, and `web` runs
`akeeba-e2e/web` on its default vhost (`AllowOverride All`, which `OpenBasedirTest`'s `.htaccess`
relies on). `run.sh` calls `../buildfiles/docker/e2e/images.sh ensure` for each before bringing the
stack up, which builds an image only when it is missing or its Dockerfile changed. SocialMagick's own
settings are bind-mounted into them: `docker/config/php.ini` into both PHP services, and
`docker/config/php-open-basedir.ini` into `php-open-basedir` only. A PHP extension the suite needs
goes into that shared image, never into a project-local Dockerfile.

Apache only, no NginX: SocialMagick's deny-all `.htaccess` files are defence in depth behind the
`_JEXEC` guard in every PHP file, and nothing it serves depends on the web server. No mail service:
SocialMagick sends no mail.

The ports (8210 / 33321) and the Compose project name (`socialmagick-e2e`) were chosen not to collide
with the sibling Akeeba harnesses; `docker/env.dist` lists theirs.

## Fixtures

`assets/e2e-provision.php` runs **inside** the `php` container and builds the fixtures with Joomla's
own Table classes, because categories, articles, user groups and the asset tree are nested sets that
hand-written SQL would get subtly wrong. It writes `docker/www/e2e-manifest.json`; tests look ids up
by name through `SiteProvisioner`.

- **Users:** the installer's Super User; `manager` (stock Manager, no rights on SocialMagick);
  `author` (front-end submission); `alice` (Registered); `smviewer` (a custom group holding
  **only** `core.manage` on `com_socialmagick`, the fixture that tells "may open the component" apart
  from "may create/edit/admin").
- **Content:** a public article, an article with item-level SocialMagick overrides, and items a guest
  must never learn anything about (unpublished, Registered-only, in an unpublished category, an
  unpublished contact, unpublished categories), each carrying a unique `SECRET-…` marker.
- **Options:** the component Options exactly as saving the Options page with its defaults stores
  them, and every SocialMagick plugin enabled with its defaults.
- **"Another extension":** `assets/plg_system_e2eogfixture` is a tiny system plugin standing in for a
  template or an SEO extension. While enabled it sets OpenGraph tags (its `tags` parameter) on every
  front-end HTML page in `onBeforeRender`, at a priority above SocialMagick's. Provisioning installs it
  **disabled**; a test turns it on with `enableOgFixture()` and `tearDown()` turns it off again. It is
  not part of the SocialMagick package, so `UninstallTest` leaves it alone.

`assets/e2e-probe.php` is copied into the web root and answers "who is this session, and what may
they do?" as JSON, so tests never parse a template's markup to find that out.

## The test classes

| Class | What it covers |
|---|---|
| `HarnessTest` | The fixtures and the stack themselves, including that com_content really hides every secret fixture. |
| `FrontendOpenGraphTest` | Tags, image generation and reuse, both renderers, JPEG/PNG/WebP, the Options, item overrides, category and contact pages. |
| `InformationDisclosureTest` | That no tag or generated image reveals an item the visitor may not see. Has a positive control. |
| `BackendTemplatesTest` | Templates list and form, CSRF, and the ACL of every controller task (copy, purge, total size, preview). |
| `ItemFormsTest` | The injected OpenGraph tab on article and menu-item forms, back-end and front-end, the group and front-end limits, and the round trip to the front-end. |
| `AutoImageTest` | Automatic intro/full-text images on article save. |
| `PreviewButtonTest` | The front-end preview button's access level, and output escaping in the preview dialog. |
| `ScheduledTaskTest` | The "remove old images" task, run through `cli/joomla.php scheduler:run`. |
| `UninstallTest` | Uninstalling the package through the CLI, then reinstalling it. |

Where the product is currently wrong the test does **not** assert the buggy behaviour: it calls
`assertOrKnownIssue()`, which skips with the issue number from `known-issues.md` (git-ignored, at the
repository root) and starts passing once the bug is fixed.

## The version matrix

The supported range is declared in `composer.json` (`extra.akcompat`) and enforced by the package
installer, `component/script.socialmagick.php`: **PHP 8.1 to 8.6, Joomla 5.4.0 up to (not including)
6.3**. `run.sh` reads the bounds from that installer script, the same place the installer reads them,
and refuses a version outside them before touching Docker.

The Joomla/PHP environments are **committed, not configured**. `JOOMLA_MATRIX` lives in
`docker/e2e/matrix` of the sibling `buildfiles` repository, shared by every Joomla project, and is
currently:

| Joomla | PHP | |
|---|---|---|
| 5.4 | 8.1 | The oldest Joomla and PHP this project supports |
| 6 | 8.5 | The latest stable Joomla 6 (`6` resolves to it) on the newest PHP |

They are deliberately not in `env.dist` or `.env`: `.env` is git-ignored and copied once, so anything in
it goes stale and differs between machines. `run.sh` sources the committed files after `.env`, so a
stale `.env` cannot shadow them. For a one-off, use `run.sh --joomla=6.0 --php=8.3`; to change what
everybody tests, edit the committed file and let `audit-e2e-matrix` check the result.

- **Joomla 5.4** is the declared floor, and the only branch still running on **PHP 8.1** (Joomla 6
  requires 8.3). Two code paths fork on the major version and are exercised by the suite:
  `ViewBehavioursTrait::behaviourMultiselect()` (`HTMLHelper` `behavior.multiselect` on 5, script
  options plus the web asset on 6 — the templates list) and `LegacyObjectTrait` (Joomla 5's
  `CMSObject::getProperties()` versus plain public properties — the template edit form).
- **The latest Joomla 6** is the newest released branch and the day-to-day default. Joomla 6.0 is no
  longer in the matrix; use `--joomla=6.0 --php=8.3` for it.
- **PHP 8.1 and 8.5** bracket both image renderers: GD's and Imagick's behaviour (and their PHP
  bindings) differ across that span, and every image test runs through one or both of them. 8.5 is
  the newest `php:*-fpm` image, so it is the practical ceiling even though 8.6 is claimed.

A green run on the default pair alone says nothing about Joomla 5.4 or PHP 8.1. Run `--matrix`
before a release. When a new PHP or Joomla release ships, or the declared range moves, realign the
matrix with the `audit-e2e-matrix` workflow rather than editing version numbers piecemeal.

