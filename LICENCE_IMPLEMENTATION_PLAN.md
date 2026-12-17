# Telequill NMS – Offline Licence Enforcement: Implementation Plan

## Goal

- Limit each client installation to the **users**, **total switches** and **switches per model** in a signed licence.
- The client must not be able to raise the limits by editing files, the database or the clock, or by copying a licence to another server.
- **No internet on the client side**: the licence is checked on the server, and files travel by USB, email or WhatsApp.
- **No commercial PHP encoder** (SourceGuardian etc.). The protected part is a small **Go licence agent**, compiled by the vendor and shipped as a binary only.

## Architecture

```
        VENDOR OFFICE                               CLIENT SERVER (Docker image, no internet)
 ┌──────────────────────────┐                ┌──────────────────────────────────────────┐
 │ License Manager (Laravel)│  licence file  │ telequill-licd  (compiled Go, no source) │
 │ + PRIVATE key            │ ─────────────► │  · public key compiled into the binary   │
 │ (never shipped)          │  USB / email   │  · checks signature, Install ID,         │
 │                          │ ◄───────────── │    expiry, serial, clock                 │
 └──────────────────────────┘  request file  │  · every 5 min: disables extra users /   │
                                             │    switches DIRECTLY in MySQL            │
                                             │  · answers PHP on a unix socket (HMAC)   │
                                             │            ▲                             │
                                             │            │ status / usage / can-add    │
                                             │ NMS (PHP) ─┘ thin client, no secrets     │
                                             └──────────────────────────────────────────┘
```

## Licence rules (already built in PHP, moving into the agent)

| Rule | Behaviour |
|---|---|
| `max_users` | Adding a user is refused at the limit; users over the limit (newest first) are disabled |
| `max_devices` | Adding a switch is refused at the limit; switches over the limit (newest first) are disabled |
| `model_limits` `{key: count}` | Key = hardware (`AS300/56/XC`) or family/speed (`switchv1alphabridge/100g`). Switches over a model's limit are disabled |
| Unlisted model | Counts only toward `max_devices` |
| Oldest kept | Ordered by `device_id`; new devices never push out old ones |
| Licence missing / invalid / expired | Nothing new can be added; nothing is disabled; monitoring continues |
| Release | When a licence allows a blocked device or user again, it goes back to its previous state |

## Phase 0 – Setup (½ day)

- Install Go on the **build machine only** (clients never need it).
- Signature type: **keep RSA-2048 / SHA-256**, so the existing License Manager keys and licences stay valid.
- Create a private repo `telequill-licd` that is **never shipped**.
- Agree the new licence fields: `install_id`, `serial`, `issued_at`.

**Done when:** `go build` produces one static binary.

## Phase 1 – License Manager, vendor side (1 day)

Project: `/home/kunal/Licence`

| Task | Detail |
|---|---|
| New columns | `install_id` (string, `*` = any server), `serial` (goes up automatically), `issued_at` |
| Signed data | Add `install_id`, `serial`, `issued_at` to `LicenseService::createLicenseFile()` |
| Serial | Goes up on create, edit and regenerate, so every new file has a higher serial |
| Request-file import | Create page: upload `telequill-request.txt`, which fills in the Install ID and shows the client's current usage |
| Defaults | Expiry = today + 1 year; Install ID required (`*` only after confirming it's a trial) |
| Keep | Max Users, Max Switches, Switches per Model (already done) |

**Done when:** a licence file contains `install_id`, `serial` and `issued_at`; editing raises the serial; a request file fills in the form.

## Phase 2 – Licence agent `telequill-licd` (Go, 3–4 days)

### Layout

```
cmd/licd/main.go        start, flags, socket server, 5-minute timer
internal/licence/       parse + verify (RSA-SHA256, public key compiled in)
internal/installid/     Install ID = SHA256(/etc/host-machine-id + product salt) → XXXX-XXXX-XXXX-XXXX
internal/state/         encrypted state file: highest serial, latest date seen
internal/limits/        plan(): same rules as the current PHP LicenceLimits
internal/db/            MySQL: count users/devices, disable/enable, devices_attribs, eventlog
internal/api/           unix socket, JSON request/response, HMAC-signed replies
```

### Tasks

| Task | Detail |
|---|---|
| Verify | Signature, then `install_id` (`*` or equal), then expiry, then `serial >= state.max_serial` |
| Clock guard | `now < state.last_seen - 24h` → status `clock_rollback` (counted as invalid) |
| State file | `/data/licd/state.bin`, AES-GCM, key = HKDF(machine-id + salt). Missing or tampered while a licence is installed → `state_tampered`; created on first run |
| Licence location | `/data/licd/license.key` (Docker volume); the `reload` command reads it again |
| Enforce | Every 5 minutes and on reload. **Switches:** attrib `licence_blocked` = `{reason, was_disabled}`. **Users:** `enabled=0` + block mark (table `licence_user_blocks`). Invalid licence → no enforcement, adding blocked |
| Socket API | `/run/licd.sock`: `status`, `usage`, `can_add_user`, `can_add_device`, `reload`, `request_file` (JSON) |
| Signed replies | PHP sends a random nonce; the agent replies with HMAC(nonce + body) using a key derived from the machine ID, so a fake socket can't answer "unlimited" |
| Event log | Writes to the `eventlog` table when it disables or enables something |
| Build | `CGO_ENABLED=0 go build -trimpath -ldflags="-s -w" -o telequill-licd ./cmd/licd` (optionally `garble build`) |

**Done when:** `telequill-licd status` gives the right valid/invalid status, with a reason, for every case in Phase 6.

## Phase 3 – NMS PHP side (2 days)

Project: `/var/data/Telequill_Install/examples/compose/telequill`

| Task | Detail |
|---|---|
| `app/Services/LicenceLimits.php` | Becomes a thin client: socket call + HMAC check + 30-second cache. Agent missing or bad reply → `agent_unavailable` → adding blocked. Remove the public key and signature code from PHP |
| `app/Observers/LicenceObserver.php` | Unchanged (asks `can_add_*`); also stops a blocked user being re-enabled |
| User login | Blocked users can't log in because `enabled=0` (existing LibreNMS check) |
| Remove | Route `/license/upload-key`, the "Update public key" box, `resources/licence/vendor_public.key` |
| Licence upload | Save to `/data/licd/license.key`, call `reload`, show the result (accepted / why rejected) |
| License page | Install ID with a Copy button, **Download request file** button, 30-days-before-expiry warning, agent status |
| Create User page | Unchanged (gets its numbers from the agent through `LicenceLimits`) |
| Old `CheckLicense` | Keep, or retire once the agent covers expiry (decide in Phase 6) |
| API | `GET /api/v0/licence` unchanged (data now comes from the agent) |

**Done when:** every page works with the agent running; with the agent stopped they show "agent unavailable" and adding is blocked.

## Phase 4 – Docker and offline packaging (1 day)

| Task | Detail |
|---|---|
| Image | NMS code **copied into the image** (no source bind mount for clients); agent at `/usr/local/bin/telequill-licd` |
| Start-up | Agent added to the container's process supervisor, started before the web server |
| Compose | `- /etc/machine-id:/etc/host-machine-id:ro` and volume `licd-data:/data/licd` |
| Offline bundle | `docker save` → `telequill-<ver>.tar` + `compose.yml` + `install.sh` (docker load, compose up) + `update.sh` |
| Leave out | `.git`, License Manager, private key, Go source, test files |
| Offline check | No CDN or outside links in the shipped views (grep for `http`) |

**Done when:** a fresh install from USB on a machine with no internet comes up, shows the Install ID, and accepts a licence.

## Phase 5 – Offline workflow and documents (½ day)

### Activation (no internet at the client)

1. Client installs from USB: `docker load < telequill-<ver>.tar`, then `docker compose up -d`.
2. Client opens **License** page, copies the **Install ID** or clicks **Download request file**.
3. Client sends the request file to the vendor (USB / email from another PC / WhatsApp).
4. Vendor: License Manager → Create Licence → import the request → set users / switches / models / expiry → download the licence file.
5. Vendor sends the licence file back.
6. Client: License page → **Upload licence** → the agent checks it offline → limits apply immediately.

### Everyday cases

| Situation | Handling |
|---|---|
| More users or switches | New request file → vendor edits the licence (serial goes up) → client uploads |
| Renewal / AMC | Same steps with a new expiry; the page warns 30 days ahead |
| Expired | Monitoring continues; adding is blocked; nothing is turned off |
| Server replaced or reinstalled | New Install ID → new licence. A Docker rebuild on the same host keeps the same ID |
| Trial | Install ID `*` and a short expiry (e.g. 30 days) |
| Remote cancellation | Not possible offline → use 1-year expiries matching the AMC |

### Documents

- Client guide (1 page): install → request file → upload licence.
- Vendor guide (1 page): import request → set limits → issue; renewals; server replacement; trials.
- Private key safety: back up `storage/app/private/keys/licence.key` to 2 places, stored encrypted. Losing it means issuing every licence again.

## Phase 6 – Testing (1–2 days)

| # | Case | Expected |
|---|---|---|
| 1 | Valid licence, under the limits | Everything allowed |
| 2 | Users or switches at the limit | Adding refused (web, API, `lnms`, auto-discovery, LDAP login) |
| 3 | Over a model or total limit | Newest disabled within 5 minutes; event log written |
| 4 | Bigger licence uploaded | Released at once, previous state restored |
| 5 | Edited licence / own key / self-signed | Invalid |
| 6 | Licence from another server | Install ID doesn't match → invalid |
| 7 | Older licence (lower serial) | Refused |
| 8 | Clock set back 2 days | `clock_rollback`, adding blocked |
| 9 | State file deleted or edited | `state_tampered` |
| 10 | Agent stopped | `agent_unavailable`, adding blocked |
| 11 | Fake socket returning "unlimited" | HMAC check fails, blocked |
| 12 | Database edited to re-enable a switch or user | Disabled again within 5 minutes |
| 13 | Container rebuilt on the same host | Same Install ID, licence still valid |
| 14 | Install and update from USB, no network | Works |

## What each attack costs the client

| Client tries | Result |
|---|---|
| Edit the licence, swap a key, put back an old licence, set the clock back | Blocked by the agent |
| Copy the licence to another server | Install ID doesn't match → invalid |
| Edit the PHP code to skip checks | Adding works, but the agent disables the extras within 5 minutes |
| Edit the database | Put back within 5 minutes |
| Stop the agent | No agent → nothing new can be added |
| Stop the agent **and** edit the PHP | Only this gets around it, and it's a deliberate break covered by the licence agreement |

## Schedule

| Phase | Depends on | Estimate |
|---|---|---|
| 0 Setup | — | ½ day |
| 1 License Manager | 0 | 1 day |
| 2 Licence agent | 0, 1 (file format) | 3–4 days |
| 3 NMS PHP | 2 (socket API) | 2 days |
| 4 Docker / packaging | 2, 3 | 1 day |
| 5 Documents | 1–4 | ½ day |
| 6 Testing | all | 1–2 days |
| **Total** | | **about 9–11 working days** |

Phases 1 and 2 can run in parallel once the licence fields are agreed in Phase 0.

## Already built (kept, only the data source changes in Phase 3)

- **License Manager:** Max Users, Max Switches and Switches per Model fields; Edit re-signs the licence file.
- **NMS:**
  - `LicenceLimits` rules (total and per-model; unlisted models count toward the total only; oldest kept);
  - `LicenceObserver` add-user / add-switch checks;
  - 5-minute enforcement;
  - `lnms licence:enforce [--dry-run]`;
  - License page usage tiles and Limits card;
  - Create User licence card;
  - `GET /api/v0/licence`;
  - licence uploads limited to admins.
