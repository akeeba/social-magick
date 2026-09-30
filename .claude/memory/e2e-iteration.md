# E2E harness iteration

Lessons from the security-audit remediation cycle (2026-09-30), when dozens of `run.sh`
cycles were needed.

## Why: `UninstallTest` reinstalls the package, wiping hot-patches

`UninstallTest` uninstalls the package and **reinstalls it from the same `release/` ZIP**
run.sh installed. Any file copied into the container with `docker cp` (to iterate quickly)
is silently overwritten the moment that test runs — the symptom looks like a fix that
"vanished". Always verify against a fresh full `run.sh` (it rebuilds the ZIP with
`phing git` first); `docker cp` is only safe for runs filtered to exclude `UninstallTest`.

## How to apply

- Iterate with `tests/integration/docker/run.sh` end to end; a full cycle is ~2–3 minutes.
  `--keep-containers` leaves the site up for targeted `phpunit -c phpunit-integration.xml
  --filter ...` runs, but remember the site then holds the last built package, not your
  unbuilt edits.
- Never pipe a background `run.sh` through `tail`: PHPUnit failure details scroll above
  the cut. Redirect to a file (`run.sh > /tmp/run.log 2>&1`) and grep it afterwards.
- After any `run.sh` (or `phing git`), the unit suite is broken until `composer install`
  runs again — the build installs Composer deps with `--no-dev`
  (`tests/bootstrap.php` dies with a clear message; see known-issues.md #18).

## Joomla backend edit flows in the tests

The harness's proven pattern for opening an item's edit form is
`GET administrator/index.php?option=com_X&task=x.edit&id=N` (note `id`, **not** `cid[]`),
then `GET ...&view=x&layout=edit&id=N` for the form, then POST to the same URL with
`task=x.save`. Deviating (e.g. `cid[]`) leaves no edit id registered and the form
redirects to the list.

## Folding fix-ups into already-pushed-local commits

`git commit --fixup=<sha>` + `GIT_SEQUENCE_EDITOR=: git rebase --autosquash <sha>^`
works well (rebases re-sign via the 1Password agent). Gotchas: the rebase refuses on a
dirty tree — stash incidental IDE churn (e.g. `.idea/php.xml`) first, rebase, then
`git stash pop`.
