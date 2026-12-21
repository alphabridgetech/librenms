# Telequill

Telequill is a fork of LibreNMS. LibreNMS is pulled from the `upstream` remote, and those pulls must not conflict with Telequill.

## Never change existing LibreNMS code

- Do not edit, move or delete any file that comes from LibreNMS (anything that exists in `upstream/master`), including `AGENTS.md`. Check with `git cat-file -e upstream/master:<path>`: if it succeeds, the file is LibreNMS'.
- Put every Telequill change in a Telequill-owned file instead:
  - views: `resources/views/telequill/` (a file at the same path overrides the LibreNMS view; prefer a view composer that pushes onto a stack over copying a whole view)
  - routes: `routes/telequill-web.php`, `routes/telequill-api.php`, `routes/telequill-console.php`
  - PHP: classes named `Telequill*` or under a `Telequill` namespace, wired in from `app/Providers/TelequillServiceProvider.php` and `TelequillViewServiceProvider.php`
  - settings: `resources/definitions/telequill_config_definitions.json` (merged over LibreNMS' definitions)
  - a LibreNMS class that cannot be extended: a full copy under `resources/telequill-overrides/`, registered in `TelequillServiceProvider::OVERRIDE_FILES`
- No hard-coded values (IPs, credentials, paths, URLs): use settings, config or `route()`.
- Delete nothing from Telequill either: move code, do not remove it.

## Telequill copies of LibreNMS code

Check these against LibreNMS after every upstream pull:

- `resources/telequill-overrides/LibreNMS/Alert/RunAlerts.php` (copy of `LibreNMS/Alert/RunAlerts.php`)
- `app/Services/TelequillProbeScanner.php` (copy of the `LibreNMS/Scan/NetworkScanner.php` scan loop)
- `resources/views/telequill/device/auto-discovery.blade.php` (based on `resources/views/first-run/index.blade.php`)
