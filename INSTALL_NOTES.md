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

## 2. Telequill theme

The theme loads automatically from `config.d/telequill-theme.php`, which sets
`webui.custom_css` to `css/telequill-theme.css?v=...`. A plain `git pull` brings the design;
no database setting is needed.

- After every edit to `html/css/telequill-theme.css`, change the `?v=` value in
  `config.d/telequill-theme.php` so browsers refetch the file.
- If the design is missing on a machine, check that `webui.custom_css` is not set to something
  else in the database (a database value overrides the file), then hard-refresh (Ctrl+Shift+R).
- Device pages use view copies in `resources/views/telequill/` (registered in `bootstrap/providers.php`).
  After a pull, clear the caches:

```bash
docker exec telequill sh -c 'cd /opt/librenms && php artisan view:clear && php artisan config:cache && pkill -USR2 php-fpm'
```
