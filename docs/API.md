# Mobile API v1

Base: `{site}/api/v1`. JSON in and out. Same contract as the Qudroid app client (`lib/core/api.dart`):

```json
{ "success": true, "message": "…", "data": …, "meta": { … } }
```

Errors: HTTP 4xx/5xx with `message`, and for validation `errors: { field: ["…"] }`; sign-in failures carry
`code: "invalid_credentials"`. Authenticate with `Authorization: Bearer {token}` (Laravel Sanctum).

| Method | Path | Notes |
|---|---|---|
| GET | `app/config` | public; `name`, `api_version: 1`, `eggs_per_crate`, `bag_weight_kg`, `color` |
| POST | `auth/login` | `login` (email, username or phone), `password`, `device_name` → `token`, `user` |
| POST | `auth/forgot-password` | `email` |
| GET | `auth/me` | user with `roles`, `permissions` (`*` for Super Admin) and `modules` (`poultry`, `livestock:{slug}`, `reports`, `sales`) |
| POST | `auth/logout`, `auth/logout-all` | |
| GET | `dashboard?period=last_30` | `summary` (every metric), `birds_now`, `feed`, `observations`, `flocks`, daily `trend`; `meta.metrics` = catalogue |
| GET | `flocks?status=active\|all` | |
| GET | `flocks/{id}?period=` | flock + `lifetime`, `summary`, `weekly`, `issues` |
| GET | `flocks/{id}/entries?from&to&per_page` | paged, newest first; `meta.page/last_page/total` |
| POST | `flocks/{id}/entries` | save a day (creates, or updates that date): `entry_date`, `daily_mortality`, `daily_feeds`, optional `birds_stolen`, `birds_culled`, `sick_bay`, `available_feeds`, `eggs_produced`, `eggs_sold`, `broken_egg`, `bad_eggs` (pieces), `drugs`, `notes`, `avg_weight_g`, `reported_birds_alive` |
| DELETE | `entries/{id}` | |
| GET | `livestock/types` | active types with `fields` (build forms from them) and `units` |
| GET | `livestock/units/{id}` | unit + `summary`, `monthly`; `meta.metrics` |
| GET | `livestock/units/{id}/records` | paged |
| POST | `livestock/units/{id}/records` | `record_date`, `values: {field_key: value}`, `notes` (creates or updates that date) |
| DELETE | `livestock/records/{id}` | |
| GET | `reports` | saved reports with PDF / Excel links |
| GET | `reports/{id}?period=` | `metrics`, `rows`, `total`, `chart` (`labels`, `series`) |

Periods: `last_7, last_30, last_90, this_month, last_month, this_year, last_12m, all, custom` (+ `from`, `to`).
Permissions are the web ones (e.g. `Create daily-entry`, `Create livestock record`, `View reports`).

## Farm app endpoints (added for the phone app)

| Method | Path | Needs | What |
|---|---|---|---|
| GET | `app/strings?lang=en\|yo\|pcm` | none | App wording; `meta.checked` false until a native speaker has checked it |
| GET | `my-day` | signed in | Alerts, planned work, vaccinations due in 3 days, machines to service, weather, advice |
| GET | `alerts` | signed in | Alerts this user may see |
| POST | `alerts/dismiss` | signed in | `key`, optional `days` to snooze |
| GET | `weather` | signed in | Forecast days, advice, spray windows |
| GET | `diary/options` | Create diary entry | Activity types, land units, seasons with plots, flocks, lands, workers |
| GET | `diary?date=` | View diary | Entries of a day |
| POST | `diary` | Create diary entry | Multipart. `photos[]` (≤6), `voice_note`, `transcript`, `client_id` (sent twice = kept once), `recorded_offline` (fills the late reason). Area (`area_value`, `area_unit`) required for field work |
| POST | `attendance/scan` | Record attendance | `code` = text of the staff card QR |
| GET | `water/options` | Record water | Purposes, sources, flocks, seasons, lands |
| POST | `water/uses` | Record water | `used_on`, `purpose`, `method` (meter, pump_minutes, containers, tank, estimate) and the figures |
| POST | `sms/inbound?token=` | SMS_WEBHOOK_TOKEN | Provider callback. `from`/`text` or `sender`/`message`. Format `A D2 F3.5 E1240 [S] [B] [X] [Y]` |

Daily flock records from the phone use `POST flocks/{id}/entries`. A second send for the same date updates the day, so resending is safe.
