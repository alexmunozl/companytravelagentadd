# OHIP Webapp — Nginx + PHP-FPM — Env-only friendly

This repo is designed for Docker platforms (like Hostinger Docker Manager).

## Two modes

### Mode A — Env-only (recommended for containers)
- Set `ENV_ONLY=1`
- Configure all OHIP settings via environment variables
- No Settings UI changes (settings.php shows a “disabled” message)
- With `NO_FILE_WRITES=1`:
  - token cache goes to `/tmp`
  - logs go to stdout (`docker logs`)

### Mode B — Settings UI (writes .env)
- Leave `ENV_ONLY` unset or `0`
- Use `settings.php` to save `.env` inside the container filesystem
- If your platform uses ephemeral FS, prefer Env-only mode.

## Required environment variables

- `OHIP_BASE_URL`
- `OHIP_TOKEN_PATH` (usually `/oauth/v1/tokens`)
- `OHIP_CLIENT_ID`
- `OHIP_CLIENT_SECRET`
- `OHIP_APP_KEY`
- `OHIP_HOTEL_ID`
- `OHIP_ENTERPRISE_HEADER` (e.g. `enterpriseId`)
- `OHIP_ENTERPRISE_ID` (e.g. `BHE`)
- `OHIP_SCOPE` (e.g. `urn:opc:hgbu:ws:__myscopes__`)

Recommended in containers:
- `ENV_ONLY=1`
- `LOG_STDOUT=1`
- `NO_FILE_WRITES=1`

## Local run
```bash
docker compose up --build
```
Open:
- http://localhost:8080/

## Pages
- `/` or `/index.php` : upload CSV and run batch
- `/settings.php` : disabled in env-only mode; enabled otherwise
- `/health.php` : environment checks
- `/logs.php` : only works when `LOG_STDOUT=0`

## CSV
Headers:
- `reservationId`
- `companyProfileId`
- `companyName` (optional)


## Token test endpoint
- `/test-token.php` : requests token only and returns redacted JSON

## Notes
- Nginx fastcgi timeouts increased to 180s to avoid 504 masking PHP/cURL errors.


## OAuth token
The token request uses HTTP Basic Auth with client_id:client_secret (matches Postman). The form body sends grant_type + scope.


## Troubleshooting Company link payload
Set `OHIP_PUT_MODE` to control which request field is used:
- `reservationGuests` (default in `auto`)
- `attachedProfiles`
- `reservationProfiles`

Example:
- `OHIP_PUT_MODE=reservationGuests`

The app logs the chosen payload keys as `ohip.put.payload.keys`.
In Dry Run, the response includes the full payload under `payload`.


## Company link via reservationProfiles (recommended)
Your Postman collection builds Company/TravelAgent links under:

`reservations.reservation[].reservationProfiles.reservationProfile[]`

This build supports `OHIP_PUT_MODE=reservationProfiles` and will:
1) GET reservation
2) Read existing `attachedProfiles`
3) Merge existing profiles + Company profile
4) PUT reservation with `reservationProfiles.reservationProfile` list

Env vars:
- `OHIP_PUT_MODE=reservationProfiles`
- `OHIP_MERGE_EXISTING_PROFILES=1` (default)


## Update payload
This build uses the exact Postman-proven PUT payload: reservations[] + reservationProfiles.reservationProfile[].
APP_VERSION=20260306-135223


## Merge reservationProfiles
This build GETs reservation and merges existing reservationProfiles.reservationProfile[] before PUT.
Env: OHIP_MERGE_EXISTING_PROFILES=1 (default)
APP_VERSION=20260306-141622


## RoomStay passthrough for PUT
This build:
1) GETs reservation by id: `/rsv/v1/hotels/{hotelId}/reservations/{reservationId}`
2) Extracts `roomStay` from the GET response
3) Includes that `roomStay` object in the PUT payload alongside `reservationProfiles`

Reason: some tenants require `roomStay` to be present for profile-link updates to apply.

APP_VERSION=20260309-135810


## Company-only reservationProfiles + roomStay
This build:
- GETs `/rsv/v1/hotels/{hotelId}/reservations/{reservationId}`
- Extracts `roomStay`
- PUTs company link with ONLY the new Company profile (no merge of existing profiles), plus `roomStay`

APP_VERSION=20260309-141257


APP_VERSION=20260309-141449
Token endpoint default set to /oauth/v1/tokens.


## Login
This build adds a simple session-based login.
Env:
- APP_LOGIN_EMAIL
- APP_LOGIN_PASSWORD
Default email is alex@ad-consultingservices.com.
APP_VERSION=20260309-142022


## Final behavior for this build

This build performs exactly this flow:

1. `GET /rsv/v1/hotels/{hotelId}/reservations/{reservationId}`
2. Extract `roomStay`
3. `PUT /rsv/v1/hotels/{hotelId}/reservations`
4. Send only:
   - `reservationIdList`
   - `reservationProfiles.reservationProfile[]`
   - `roomStay`

Notes:
- Sends **only the new Company profile**
- Does **not** merge existing profiles
- Includes the full `roomStay` from the GET because this tenant requires it
- Includes login, OAuth token handling, Docker/nginx/php-fpm deploy structure, CSV batch, logging, and dry-run


## Company + Travel Agent mode
This build supports both Company and Travel Agent reservation profile attach.

UI:
- Select update type: `Company` or `TravelAgent`

Payload logic:
- GET reservation by id
- Extract `roomStay`
- PUT reservation with:
  - `reservationIdList`
  - `reservationProfiles.reservationProfile[]`
  - `roomStay`

Travel Agent specifics:
- Also injects `roomStay.roomRates[].stayProfiles[]` with `reservationProfileType = TravelAgent`, based on the uploaded example payload. fileciteturn6file0

CSV:
Preferred headers:
- `reservationId`
- `profileId`
- `profileName` (optional)

Compatible headers:
- `companyProfileId`
- `travelAgentProfileId`
- `companyName`
- `travelAgentName`

Progress:
- live processing page with:
  - total processed
  - success
  - failed
  - time elapsed
