# Analytics Reporting API

Version 1. Read-only reports over the events collected by the [event collection mutation](event-collection-api.md), for
the marketing dashboard.

Base path: `/api/analytics/v1/reports`

| Method | Path | Returns | Access |
|---|---|---|---|
| `GET` | `/summary` | Totals for the period | `reports` |
| `GET` | `/timeseries` | Totals per day, week or month | `reports` |
| `GET` | `/breakdown` | Totals per platform, community, section, campaign ... | `reports` |
| `GET` | `/content` | Figures for every content item | `reports` |
| `GET` | `/content/{content_type}/{content_id}` | Figures for one item | `reports` |
| `GET` | `/options` | Values to offer in dashboard filters | `reports` |
| `GET` | `/users` | Users who match, one row per user | `users` |
| `GET` | `/user-events` | Their events, one row per event | `users` |

## Authentication

Every request needs an API key:

```
Authorization: Bearer eng_YOUR_KEY
```

A server administrator creates keys. The key is shown once; only a hash is stored.

```bash
php artisan engagement:api-key create "Marketing dashboard"            # totals only
php artisan engagement:api-key create "CRM export" --users --days=90   # also names and units
php artisan engagement:api-key list
php artisan engagement:api-key revoke 2
```

| Access | Allows |
|---|---|
| `reports` | Counts and rates. No personal data. Every key has it. |
| `users` | The two user reports: user id, name, units and communities. Only with `--users`. |
| `segments`, `send` | Managing [segments and campaigns](segments-and-campaigns.md). Only with `--segments`, `--send`. |

Keys expire after 365 days unless `--days` says otherwise (`--days=0` never expires).

Call the API **from your server**. A key placed in a browser or a mobile app can be read by anyone. App user tokens
are not accepted here, and an API key cannot send events.

Each request for user data is written to the application log with the key, filters, page, row count and IP address.
Responses carry `Cache-Control: no-store`.

Rate limit: 120 requests per minute per IP address.

## Filters

All reports accept the same filters (`/options` accepts none). Filters combine with **and**; several values of one
filter combine with **or**. Send several values as `platform=ios,android` or `platform[]=ios&platform[]=android`.
Up to 50 values per filter. An empty parameter is ignored; an unknown parameter is refused with `422`.

| Parameter | Meaning |
|---|---|
| `from`, `to` | Dates `YYYY-MM-DD`, both included, in the application's time zone. Default: the last 30 days. At most 366 days |
| `platform` | `ios`, `android`, or `unknown` (backend-recorded events without a platform header) |
| `app_version` | For example `3.4.0` |
| `name` | Event name, for example `banner_click` |
| `action` | `impression`, `click`, `open`, `view`, `submit` ... |
| `section` | Area of the app, for example `banners`, `news`, `popups` |
| `screen` | Screen name. Commas are part of the name; use `screen[]=` for several |
| `content_type` | `offer_banner`, `poll_banner`, `news`, `popup`, `notification`, `offer`, `poll` ... Events are stored as `news` |
| `content_id` | Item id. Combine with `content_type`, because ids repeat across types |
| `campaign_id` | Campaign id sent by the app |
| `user_id` | Signed-in user id |
| `community` | Community (city) id, see `/options` |
| `unit` | Unit id |
| `audience` | `all` (default), `users` (signed-in) or `guests` |

`user_id`, `community` and `unit` leave out guests.

`community` and `unit` use the units a user holds **now** (owners, sub-owners, sub-renters, and renters whose lease
has not ended), not the units held when the event happened.

## Metrics

| Field | Definition |
|---|---|
| `events` | All matching events |
| `impressions` | Events with action `impression` |
| `clicks` | Events with action `click` |
| `opens` | Events with action `open` (and `content_opened`, if the usage log was ever switched on) |
| `unique_visitors` | Different people: a signed-in user once across devices, a guest once per device |
| `unique_users`, `unique_guests` | The signed-in and anonymous part of `unique_visitors` |
| `unique_viewers` | Visitors with at least one impression |
| `unique_clickers` | Visitors with at least one click |
| `engaged_viewers` | Visitors with an impression **and** a `click`, `open`, `start`, `submit` or `share` |
| `ctr` | `clicks ÷ impressions × 100`. `null` without impressions |
| `engagement_rate` | `engaged_viewers ÷ unique_viewers × 100`. `null` without viewers |

- Unique counts cannot be added across days, platforms or communities: one person may appear in several.
- Figures depend on what the apps send. Without impression events `ctr` is `null`; if clicks are sent without
  impressions it can exceed 100.
- The filters apply before counting. For example `action=click` leaves no impressions, so rates become `null`.
- Business results (payments, bookings, requests) are **not** in these reports; they come from backend records, in
  business reports (see "Business reports" in the README).

## Response shape

```json
{
  "status_code": 200,
  "message": "OK",
  "data": {},
  "meta": {
    "query": {
      "from": "2026-11-02", "to": "2026-12-01", "timezone": "UTC",
      "audience": "all", "filters": { "content_type": ["offer_banner"] }
    },
    "pagination": { "page": 1, "per_page": 25, "total": 40, "last_page": 2 }
  }
}
```

`meta.query` repeats what was applied. `meta.pagination` appears on lists. Times are ISO 8601 with offset.

Paginated reports accept `page` (default 1), `per_page` (default 25, at most 100), `sort`, and `direction`
(`desc` default, or `asc`).

## GET /summary

```
GET /api/analytics/v1/reports/summary?content_type=offer_banner&content_id=12&from=2026-11-20&to=2026-11-21
```

```json
{
  "data": {
    "events": 13, "impressions": 8, "clicks": 4, "opens": 1,
    "unique_visitors": 6, "unique_users": 4, "unique_guests": 2,
    "unique_viewers": 5, "unique_clickers": 3, "engaged_viewers": 3,
    "ctr": 50.0, "engagement_rate": 60.0
  }
}
```

Examples below omit `status_code`, `message` and `meta`.

## GET /timeseries

| Parameter | Values |
|---|---|
| `interval` | `day` (default), `week` (starts Monday), `month` |

One entry per period, oldest first, including empty periods. `period` is the first day of the period; the first and
last period only count days between `from` and `to`. Each entry has every metric.

```json
{
  "data": [
    { "period": "2026-11-20", "events": 8, "impressions": 6, "clicks": 2, "unique_visitors": 3, "ctr": 33.33 },
    { "period": "2026-11-21", "events": 5, "impressions": 2, "clicks": 2, "unique_visitors": 4, "ctr": 100.0 }
  ]
}
```

## GET /breakdown

| Parameter | Values |
|---|---|
| `by` | `platform` (default), `app_version`, `name`, `action`, `section`, `screen`, `content_type`, `campaign`, `community` |
| `sort` | Any metric, or `key`. Default `events` |

`key` is the group's value (`null` when the event had none). For `by=community`, `key` is the community id and
`label` its name; guests and users without a unit are left out, and a user with units in two communities counts in
both.

```json
{
  "data": [
    { "key": 1, "label": "Al Rehab", "events": 6, "unique_users": 2, "ctr": 50.0 },
    { "key": 2, "label": "Madinaty", "events": 3, "unique_users": 2, "ctr": 0.0 }
  ]
}
```

## GET /content

All content with events in the period.

| Parameter | Values |
|---|---|
| `sort` | Any metric, or `content_id`. Default `events`. Items without a rate sort last |

`title` is filled for content the backend knows (banners, news and events, popups, notifications, offers, polls),
also after it is deleted, and is `null` otherwise.

```json
{
  "data": [
    {
      "content_type": "offer_banner", "content_id": "12", "title": "Summer Banner",
      "events": 13, "impressions": 8, "clicks": 4, "unique_viewers": 5, "unique_clickers": 3, "ctr": 50.0,
      "first_event_at": "2026-11-20T10:00:00+02:00", "last_event_at": "2026-11-21T23:59:59+02:00"
    }
  ]
}
```

## GET /content/{content_type}/{content_id}

One item: totals, platform breakdown and a time series. Accepts `interval` and every filter except `content_type`
and `content_id`. An item without events returns zeros.

```json
{
  "data": {
    "content_type": "offer_banner", "content_id": "12", "title": "Summer Banner",
    "totals": { "impressions": 8, "clicks": 4, "unique_viewers": 5, "unique_clickers": 3, "ctr": 50.0 },
    "first_event_at": "2026-11-20T10:00:00+02:00",
    "last_event_at": "2026-11-21T23:59:59+02:00",
    "platforms": [ { "key": "ios", "events": 9 }, { "key": "android", "events": 4 } ],
    "timeseries": [ { "period": "2026-11-20", "events": 8 }, { "period": "2026-11-21", "events": 5 } ]
  }
}
```

## GET /options

No parameters. Returns `names`, `actions`, `sections`, `platforms`, `dimensions` (values of `by`) and
`communities` (`id`, `name`).

## GET /users  (access: users)

Signed-in users with at least one matching event. Guests never appear.

| Parameter | Values |
|---|---|
| `sort` | `last_event_at` (default), `first_event_at`, `events`, `clicks`, `user_id` |

Who clicked banner 12:

```
GET /api/analytics/v1/reports/users?content_type=offer_banner&content_id=12&action=click
```

```json
{
  "data": [
    {
      "user_id": 481,
      "name": "Resident Name",
      "units": [
        { "unit_id": 902, "unit_number": "101", "address": "Z1-G2-B3-101", "community_id": 1, "community": "Al Rehab" }
      ],
      "events": 2, "impressions": 0, "clicks": 2, "opens": 0,
      "platforms": ["ios"],
      "first_event_at": "2026-11-20T10:00:00+02:00",
      "last_event_at": "2026-11-21T23:59:59+02:00"
    }
  ]
}
```

With `action=click`, `first_event_at` and `last_event_at` are the first and latest click times.

`address` is zone, group, building and unit joined by `-`. `units` is empty for a user without a current unit.
A deleted account keeps its `user_id` with `name: null` and no units. Phone numbers and email addresses are never
returned.

## GET /user-events  (access: users)

The same people, one row per event.

| Parameter | Values |
|---|---|
| `sort` | `occurred_at` (default), `user_id` |

```json
{
  "data": [
    {
      "user_id": 481, "name": "Resident Name", "units": [],
      "event_id": "6f1c2c0e-7a53-4a7e-9b0e-0f3a1d2b9c11",
      "event_name": "banner_click", "action": "click", "section": "banners", "screen_name": "home",
      "content_type": "offer_banner", "content_id": "12", "campaign_id": "summer-2026",
      "platform": "ios", "app_version": "3.4.0",
      "occurred_at": "2026-11-21T23:59:59+02:00"
    }
  ]
}
```

## Errors

| Status | When | Example |
|---|---|---|
| 401 | Missing, wrong, expired or revoked key | `{"status_code":401,"message":"UNAUTHENTICATED"}` |
| 403 | The key lacks `users` access | `{"status_code":403,"message":"This key does not have \"users\" access."}` |
| 404 | Unknown path, or a malformed content type or id in the path | |
| 422 | Invalid or unknown parameter | `{"status_code":422,"message":"Invalid request.","errors":{"from":["Must be a date written as YYYY-MM-DD."]}}` |
| 429 | Rate limit; wait for `Retry-After` seconds | `{"status_code":429,"message":"Too many requests. Retry later."}` |

## Speed

With one million events in the period, single requests on a test machine took 0.5 to 4 seconds; `/content` and
`/breakdown` are the slowest. Shorter periods and filters help. Far larger volumes need pre-computed daily totals,
which are not built yet.
