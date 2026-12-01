# Segments, Push Campaigns and Push Results API

Version 1. Save audiences, send them a push, and see what happened. Admins can do the same in the dashboard under
**Engagement → Segments** and **Push Campaigns**.

API keys, the rate limit (120 requests per minute per IP address) and error shapes are as in the
[Reporting API](reporting-api.md#authentication). Base path: `/api/analytics/v1`. Bodies are JSON.

| Method | Path | Does | Access |
|---|---|---|---|
| `GET` | `/segment-rules` | Lists the conditions and their settings | `reports` |
| `GET` | `/segments` | Lists segments | `reports` |
| `GET` | `/segments/{id}` | One segment | `reports` |
| `GET` | `/segments/{id}/users` | Its members, with names and units | **`users`** |
| `POST` | `/segments/preview` | Counts a definition without saving | `segments` |
| `POST` | `/segments` | Creates a segment | `segments` |
| `PUT` | `/segments/{id}` | Changes name, description or definition | `segments` |
| `DELETE` | `/segments/{id}` | Deletes a segment | `segments` |
| `POST` | `/segments/{id}/refresh` | Recomputes the members | `segments` |
| `POST` | `/campaigns/preview` | Who a push would reach | `segments` |
| `POST` | `/campaigns` | **Sends a push** | **`send`** |
| `GET` | `/campaigns` | Lists campaigns | `reports` |
| `GET` | `/campaigns/{campaign_id}` | One campaign with its results | `reports` |
| `GET` | `/reports/push` | Push results over a period | `reports` |

```bash
php artisan engagement:api-key create "Marketing dashboard" --segments
php artisan engagement:api-key create "Campaign sender" --users --segments --send
```

Give `--send` only to a system that must send: a push cannot be taken back. Errors are `401`, `403`, `404`, `409`
(campaign ID already used), `422` (invalid input), `429`, and `503` when the feature is not configured.

Lists accept `page` and `per_page` (default 25, at most 100) and return `meta.pagination`.

## Segments

A segment is a **definition** and the list of users who matched it at its last refresh.

```json
{
  "name": "Rehab water payers who missed banner 12",
  "description": "optional",
  "definition": {
    "match": "all",
    "conditions": [
      { "rule": "community", "ids": [1] },
      { "rule": "payments", "outcome": "successful", "types": ["water"], "days": 90 },
      { "rule": "engagement", "action": "click", "content_type": "offer_banner", "content_id": "12", "exclude": true }
    ]
  }
}
```

`match`: `all` (every condition, the default) or `any`. `exclude: true` turns a condition into "users who do
**not** match it". 1 to 20 conditions. Deleted accounts are never members.

**When members change:** on create, on a definition change, on `refresh`, before every campaign preview and send,
and once a day at 03:00 (Laravel scheduler).

### Rules

"Period" means `days` (the last N days, moving forward at each refresh) **or** `from` / `to` (`YYYY-MM-DD`).
Without them there is no time limit. List settings take one or more values.

| `rule` | Matches users who ... | Settings (**bold** = required) |
|---|---|---|
| `engagement` | did something in the app: banner, news, event, popup, club, service taps | **`action`** (`impression`, `click`, `open`, `dismiss`, `view`, `start`, `submit` ...), `section`, `content_type`, `content_id`, `campaign_id`, `min_times`, period |
| `activity` | used the app (events or backend calls). Exclude it to find inactive users | period |

The package ships `engagement` and `activity`. Your application adds the others (for example residents of a
community, payers, ticket holders) by writing a class that implements `Contracts\SegmentRule` and listing it under
`segments.rules` (see [Extending](extending.md)). `GET /segment-rules` returns the rules installed, with their settings.

Notes:

- `engagement` and `activity` only know what has been recorded since app events were introduced. Backend calls are
  kept for 180 days by default.

### Responses

`POST /segments` returns `201`; the others `200`.

```json
{
  "status_code": 201,
  "message": "OK",
  "data": {
    "id": 3, "name": "Banner fans", "description": null,
    "definition": { "match": "all", "conditions": [ { "rule": "engagement", "exclude": false, "action": "click" } ] },
    "size": 4, "refreshed_at": "2026-11-25T12:00:00+02:00",
    "created_by": "api: Marketing dashboard", "created_at": "2026-11-25T12:00:00+02:00"
  }
}
```

`POST /segments/preview` takes `{"definition": ...}` and returns `{"size": 4}`.
`GET /segments/{id}/users` returns `user_id`, `name` and `units` (never phone or email); each read is logged.

A validation error names the condition, counting from 0:

```json
{ "status_code": 422, "message": "Invalid request.", "errors": { "definition.conditions.0.action": ["The action field is required."] } }
```

## Campaigns

A campaign is one push to one segment. It has your **campaign ID**, creates one notification (**notification
ID**), and keeps the audience definition and counts as they were when sent.

### Who receives it

`POST /campaigns/preview` with `{"segment_id": 3}`:

```json
{
  "data": {
    "segment_id": 3, "selected": 9, "eligible": 4,
    "excluded": { "account_deleted": 0, "account_blocked": 1, "no_device": 2, "turned_off_marketing": 1, "notifications_blocked": 1 }
  }
}
```

Each excluded user is counted once, under the first reason that applies. Only eligible users get the push **and**
the entry in the app's notification list.

### Send

```
POST /api/analytics/v1/campaigns
Authorization: Bearer eng_YOUR_KEY
```

```json
{
  "code": "SUMMER-2026-01",
  "name": "Summer offer",
  "segment_id": 3,
  "message": {
    "title_en": "Summer offer", "title_ar": "عرض الصيف",
    "content_en": "Open to see it", "content_ar": "افتح لمشاهدته",
    "scheduled_at": "2026-12-05 10:00:00",
    "is_important": false,
    "link_type": "news", "link_id": 41
  }
}
```

| Field | Rules |
|---|---|
| `code` | Required. The campaign ID: 3 to 64 letters, digits, `. _ -`. **Unique**, so a repeated request cannot send twice (`409`) |
| `name` | Required, up to 100 characters |
| `segment_id` | Required. The segment is refreshed first |
| `message.title_en`, `title_ar` | Required, up to 50 characters |
| `message.content_en`, `content_ar` | Required, up to 255 characters |
| `message.scheduled_at` | Optional, in the application's time zone. Empty or past = now |
| `message.is_important` | Optional, true or false |
| `message.link_type`, `link_id` | Optional pair: `news` (also events, promotions) or `poll`, and the item's id |

`201` returns the campaign. At most 10,000 recipients (`push.max_recipients`). Delivery is done by the existing
`send:scheduled-notifications` scheduler within a minute of the scheduled time. Eligibility is decided **when the
campaign is created**, also for a scheduled one.

## Push results

### What each figure means

| Figure | Meaning | Source |
|---|---|---|
| `sent.devices` | Devices a push was attempted to | backend |
| `sent.accepted`, `failed` | Devices Firebase accepted or refused. **Accepted is not delivered** | Firebase answer |
| `sent.users_reached` | Different users with at least one accepted device | backend |
| `sent.broadcasts` | Sends to a topic (all users): Firebase does not say who gets them | backend |
| `received` | The app reported `push_received` (this is delivery) | app events |
| `opened`, `clicked` | The app reported `push_open`, `push_click` | app events |
| `open_rate`, `click_rate` | Users ÷ `users_reached`, in percent. `null` for broadcasts or nothing sent | |
| `in_app.listed`, `read` | Users with the item in the app's list, and who marked it read (not affected by the platform filter) | backend |
| `in_app.opened`, `clicked` | The app reported `notification_open`, `notification_click` | app events |

`received`, `opened`, `clicked` hold `times` and `users`. Push (operating system) and the list inside the app are
counted separately.

Results exist only for pushes sent after this feature was deployed. `received`, `opened` and `clicked` stay zero
until the apps send those events with the notification's ID.

### GET /campaigns/{campaign_id}

The campaign, `results`, `by_platform`, `failures` (Firebase error codes), and `events_with_campaign_id`: other app
events that carried this campaign ID.

```json
{
  "data": {
    "campaign_id": "CMP-1", "name": "First", "segment_id": 3, "notification_id": "35610c5b-5993-4acd-ba20-23cf88483911",
    "selected": 9, "eligible": 4,
    "results": {
      "sent": { "devices": 5, "accepted": 4, "failed": 1, "users_reached": 3, "broadcasts": 0, "broadcasts_accepted": 0 },
      "received": { "times": 2, "users": 2 },
      "opened": { "times": 3, "users": 2 },
      "clicked": { "times": 1, "users": 1 },
      "open_rate": 66.67, "click_rate": 33.33,
      "in_app": { "listed": 4, "read": 1, "opened": { "times": 1, "users": 1 }, "clicked": { "times": 0, "users": 0 } }
    },
    "failures": [ { "error": "UNREGISTERED", "devices": 1 } ],
    "events_with_campaign_id": [ { "name": "banner_click", "times": 1, "users": 1 } ]
  }
}
```

### GET /reports/push

All notifications pushed in a period, campaigns or not.

| Parameter | Meaning |
|---|---|
| `from`, `to` | Dates of sending. Default: the last 30 days |
| `platform` | `ios` or `android` |
| `campaign_id`, `notification_id` | One or several, comma separated |
| `page`, `per_page` | Pages the `notifications` list |

Returns `totals` and `by_platform` over every matching notification (`users` are counted once across them),
`failures`, and `notifications` (newest first), each with `notification_id`, `campaign_id`, `title`,
`first_sent_at` and its figures.

## Push preferences (mobile apps)

For the signed-in app user, with the **same token as GraphQL** (not an API key).

| Method | Path |
|---|---|
| `GET` | `/api/analytics/v1/push-preferences` |
| `PUT` | `/api/analytics/v1/push-preferences` |

```json
{ "marketing": false, "device_permission": true }
```

| Field | Meaning |
|---|---|
| `marketing` | `false` = no campaigns or audience messages. Default `true` |
| `device_permission` | Whether the phone allows notifications, reported by the app. `false` excludes the user; `null` = unknown |

`PUT` takes either field or both and returns both. Errors: `401`, `422`, `429` (60 per minute).

Preferences apply to **campaigns** (and, for `marketing`, to messages sent from the dashboard's Audiences page).
Notifications created on the existing Notifications screen and automatic service notifications are not affected.

## Not covered

- Pushes sent for **popups** are not recorded in these results.
- No delivery confirmation from Firebase; see `received`.
