# Telequill – Post-install notes

Steps to run after a fresh install (or after restoring the database).

## 1. Fetch MAC OUI vendor data

The **MAC OUI Vendor Lookup** page (`/tool/oui-lookup`) shows
"Your install does not have any vendor data" until the `vendor_ouis` table is filled.
The daily process normally does this, but on a new install run it once by hand:

```bash
docker exec telequill sh -c 'cd /opt/librenms && lnms maintenance:fetch-ouis'
```

- Downloads the public IEEE MAC vendor list, so the server needs internet access.
- Writes only to the `vendor_ouis` table (about 59,000 entries).
- Also makes vendor names appear next to MAC addresses in the FDB and NAC tables.
- Expected output ends with: `Successfully updated. <n> modified OUIs`.

Verified on 2026-12-15: ran successfully (59111 OUIs) and `/tool/oui-lookup` then showed the search form.

## 2. Telequill theme (automatic)

`config.d/telequill-theme.php` loads the design on every request: it adds `css/telequill-theme.css`
(with `?v=` = the file's modified time, so no manual version bump) and puts the page templates in
`resources/views/telequill/` ahead of the stock ones. It does not depend on the database setting
`webui.custom_css`, the Laravel config cache or the provider cache, so a plain `git pull` is enough
and no commands are needed. Compiled views refresh by themselves within about a minute.

## 3. Network scan interval (automatic subnet scan)

Settings > Discovery > Network Discovery has **Network scan interval (m)**. Enter the number of
minutes between automatic scans of the "Autodiscovery Networks" subnets (`0` = off, the default).
It is run by `app/Providers/TelequillScanScheduleProvider.php` through the Laravel scheduler, so it
needs the scheduler to be running (it is, in the docker dispatcher) and takes effect within a minute
of saving. Output goes to `logs/autodiscovery-scan.log`.

The settings page labels come from a generated file that is not in git. After a pull, run:

```bash
docker exec telequill sh -c 'cd /opt/librenms && php artisan translation:generate && php artisan config:cache && pkill -USR2 php-fpm'
```
