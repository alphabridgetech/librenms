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
