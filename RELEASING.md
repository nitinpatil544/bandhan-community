# Releasing Bandhan Community

## Versioning (semantic)
- **PATCH** `1.0.1` – bug and security fixes only.
- **MINOR** `1.1.0` – new features that do not break existing hooks or data.
- **MAJOR** `2.0.0` – breaking changes (removed hooks, renamed tables). Announce first.

A release changes **four** places and they must agree:
1. `Version:` in `bandhan-community.php`
2. `BNDC_VERSION` in `bandhan-community.php`
3. `Stable tag:` in `readme.txt`
4. The Git tag (same number, no "v")

If the release adds a database migration, also raise `BNDC_DB_VERSION`.

## Release checklist
- [ ] `readme.txt`: changelog entry, upgrade notice if needed, `Tested up to` set to the latest WordPress
- [ ] Plugin Check passes (GitHub Action "Plugin Check" is green)
- [ ] Test on a fresh site and on an upgrade from the previous version, with and without the Pro add-on
- [ ] Merge to `main`, then tag: `git tag 1.0.1 && git push origin 1.0.1`
- [ ] The "Deploy to WordPress.org" workflow finishes green
- [ ] Check https://wordpress.org/plugins/bandhan-community/ after a few minutes

Rehearse any release first: Actions -> "Deploy to WordPress.org" -> Run workflow with **dry run** on.

## One-time GitHub setup
Repository -> Settings -> Secrets and variables -> Actions -> add `SVN_USERNAME` and `SVN_PASSWORD` (your WordPress.org login for committing).

## Routine
| When | Task |
|---|---|
| Every week | Answer new threads in the WordPress.org support forum; triage GitHub issues |
| Every WordPress release (beta) | Test the plugin; if it works, raise `Tested up to` in a patch release |
| Every month | `composer outdated` and `npm outdated`; update dependencies |
| Every security report | Reproduce, fix on a private branch, release a PATCH, then publish the advisory |

## Never do
- Never edit files directly in SVN; always release from Git.
- Never ship PHP files that are stripped or minified, nor the `bc-temp-*` test files.
