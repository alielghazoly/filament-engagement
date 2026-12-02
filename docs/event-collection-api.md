# Event Collection (GraphQL)

Version 2. The event names in this guide are an example catalog; your application defines the names it accepts in
the `catalog` setting of `config/engagement.php`.

## Mutation

| | |
|---|---|
| Endpoint | `POST /graphql`, the same as every other app request |
| Mutation | `trackEvents` |
| Batch | 1 to 100 events per call, request at most 256 KB |
| Rate limit | 120 calls per minute per user, or per device for guests; all guests behind one IP address share 1200 |

The backend allows only one top-level field per request, so send `trackEvents` on its own.

## Authentication

| Case | Header | Result |
|---|---|---|
| Signed-in user | `Authorization: Bearer <the user's token>` | Events belong to that user |
| Not signed in | none | Events are stored as anonymous |
| Expired or invalid token | any bad token | Authentication error, nothing stored: refresh the token and send again |

The user always comes from the token. `user_id` in an event is optional; when present it must equal the signed-in
user, otherwise that event is rejected. This stops events queued by one account from being counted for another.

Header `X-Device-Id`: a random id created once per installation. **Always send it for guests.** It is used to count
anonymous visitors (only a one-way hash is stored). Without it, guests are told apart by IP address and user agent,
which merges and splits visitors.

## Guest events

Guests use the same mutation and event names.

- Send **no** `Authorization` header at all, not an empty one and not `Bearer null`.
- After sign-out, remove the old token. A dead token is refused and nothing is stored.
- An event belongs to whoever **sends** it, not to who was signed in when it happened. Queue guest events separately
  and send them without a token, even after sign-in. Send a user's queued events before sign-out.
- Guests cannot use `content_type` `popup`, because `getPopup` needs a signed-in user. A popup received as a push is
  `popup_push`.
- For notifications, guests send the `id` from `guestNotifications` or `notification_id` from the push payload.
- Earlier guest events are not linked to the account after sign-in.

## Request

```graphql
mutation TrackEvents($platform: String, $app_version: String, $events: [AnalyticsEventInput!]!) {
  trackEvents(platform: $platform, app_version: $app_version, events: $events) {
    status_code
    message
    accepted
    duplicates
    retry_after
    rejected {
      index
      event_id
      errors {
        field_name
        messages
      }
    }
  }
}
```

Variables:

```json
{
  "platform": "ios",
  "app_version": "3.4.0",
  "events": [
    {
      "event_id": "6f1c2c0e-7a53-4a7e-9b0e-0f3a1d2b9c11",
      "name": "banner_click",
      "occurred_at": "2026-11-30T14:05:09+02:00",
      "screen_name": "home",
      "content_type": "offer_banner",
      "content_id": "12",
      "campaign_id": "summer-2026",
      "session_id": "b3d1f0a2",
      "properties": { "position": 1 }
    },
    {
      "event_id": "0c7e5a44-1f0e-4a8b-9c3d-5e2a7b6f1d20",
      "name": "screen_view",
      "occurred_at": "2026-11-30T14:05:02+02:00",
      "screen_name": "home"
    }
  ]
}
```

Always send the events as variables, as above.

### Fields and validation

`platform` and `app_version` may be given once for the whole call, or inside an event to override them (useful for
events queued before an app update).

In the schema every event field is optional, so that one incomplete event is rejected **alone**. The "Required" column
below is checked for each event. A field the schema does not have, or a value of the wrong type (for example a number
for `platform`), fails the **whole call** with a GraphQL error and nothing is stored.

| Field | Type | Required | Rules |
|---|---|---|---|
| `event_id` | `String` | yes | UUID, generated **once** when the event happens and reused on every retry |
| `name` | `String` | yes | A name from the catalog below |
| `occurred_at` | `String` | yes | ISO 8601 with a time zone. At most 10 minutes in the future and 30 days old |
| `platform` | `String` | yes | `ios` or `android` |
| `app_version` | `String` | yes | Up to 32 characters: letters, digits, `. _ + -` |
| `content_id` | `ID` | per event | Up to 64 characters: letters, digits, `. : _ -` |
| `content_type` | `String` | with `content_id` | May be omitted when the event allows only one type |
| `screen_name` | `String` | `screen_view` | Plain text, up to 100 characters |
| `campaign_id` | `ID` | no | Same characters as `content_id` |
| `session_id` | `ID` | no | Same characters as `content_id` |
| `user_id` | `ID` | no | Must equal the signed-in user |
| `properties` | `AnalyticsProperties` | no | JSON object with up to 20 values: text (255), number, boolean or null. Keys: `a-z 0-9 _` |

Do not send personal or secret data. Property keys containing `password`, `token`, `secret`, `otp`, `phone`,
`email`, `national_id` or `card_number` are rejected.

## Responses

### Received

Valid events are stored even when others in the same call are rejected.

```json
{
  "data": {
    "trackEvents": {
      "status_code": 200,
      "message": "Events received.",
      "accepted": 1,
      "duplicates": 1,
      "retry_after": null,
      "rejected": [
        {
          "index": 2,
          "event_id": "9a1b6c3d-2e4f-4a5b-8c7d-1e2f3a4b5c6d",
          "errors": [{ "field_name": "content_id", "messages": ["Required for this event."] }]
        }
      ]
    }
  }
}
```

- `accepted`: newly stored.
- `duplicates`: already stored under the same `event_id`; ignored.
- `rejected`: will never be accepted as sent; `index` is the position in `events`, starting at 0.

### Errors

The HTTP status of a GraphQL answer is normally 200. Check `status_code`, and `errors`.

| Where | Value | Meaning | App should |
|---|---|---|---|
| `errors` | authentication error | Bad token (or guests disabled) | Refresh the token, send again |
| `errors` | any other | Wrong query or value type, or a server problem | Fix the request; if it is a server problem, retry later |
| `status_code` | 413 | Request too large | Split the batch |
| `status_code` | 422 | No events, or more than 100 | Fix the request |
| `status_code` | 429 | Rate limit | Wait `retry_after` seconds |
| `status_code` | 503 | Not stored | Keep the events, retry later |
| HTTP | 503 | The application is in maintenance mode | Keep the events, retry later |

## What the app should do

1. Create the event with its `event_id` and `occurred_at` when it happens, and queue it locally.
2. Send in batches (for example every 30 seconds, at 20 events, and when going to the background).
3. After `status_code` 200, remove **all** sent events from the queue, including rejected ones; log the rejections.
4. In every other case (no answer, `errors`, 429, 503) keep the events and retry with increasing delays.

## Content types and ids

| `content_type` | Send as `content_id` |
|---|---|
| `offer_banner`, `poll_banner`, `news`, `poll`, `offer` | The item's id from GraphQL |
| `event` | The event's id from GraphQL (stored as `news`, where events live) |
| `popup` | The `id` returned by `getPopup` (translated to the popup on the server) |
| `popup_push` | `popup_id` from the popup's push payload (stored as `popup`) |
| `notification` | The `id` from the `notifications` or `guestNotifications` list, or `notification_id` from the push payload |

A per-user id that does not belong to the signed-in user is rejected. Sections marked "any" accept a type you choose
(`a-z 0-9 _`, for example `mall`, `club`, `service`); agree these names once so both platforms use the same ones.

## Example event catalog

"Content" says which `content_type` is allowed; **bold** means `content_id` is required.

| Section | Events | Content |
|---|---|---|
| Screens | `screen_view` | any |
| Banners | `banner_impression`, `banner_click` | **`offer_banner`, `poll_banner`** |
| News | `news_impression`, `news_click` | **`news`** |
| Events | `event_impression`, `event_click` | **`event`** |
| Popups | `popup_impression`, `popup_click`, `popup_dismiss` | **`popup`, `popup_push`** |
| Recommended for you | `recommendation_impression`, `recommendation_click` | **any** |
| Top services | `top_service_impression`, `top_service_click` | **any** |
| Nearby places | `nearby_place_impression`, `nearby_place_click` | **any** |
| Life Rewards | `reward_impression`, `reward_click`, `reward_redeem` | **any** |
| Polls and surveys | `poll_impression`, `poll_click`, `poll_start`, `poll_submit` | **`poll`** |
| Utility payments | `utility_payment_click`, `utility_payment_start`, `utility_payment_submit`, `utility_payment_abandon` | any |
| Discover / City Guide | `discover_impression`, `discover_click` | **any** |
| Services | `service_impression`, `service_click`, `service_booking_start`, `service_booking_submit` | **any** |
| Clubs | `club_impression`, `club_click` | **any** |
| Requests and complaints | `request_start`, `request_submit`, `complaint_start`, `complaint_submit` | any |
| Gate access and QR | `gate_access_open` (no content), `qr_code_generate`, `qr_code_share`, `gate_invitation_start`, `gate_invitation_submit` | any |
| Push notifications (OS) | `push_received`, `push_open`, `push_click`, `push_dismiss` | **`notification`, `popup_push`** |
| In-app notifications | `notification_impression`, `notification_click`, `notification_open` | **`notification`** |
| Sub-owner invitations | `sub_owner_invite_start`, `sub_owner_invite_submit` | any |
| Water and electricity meters | `meter_view`, `meter_read`, `meter_recharge_start` | any |

Impression: send once when the item is actually visible, not on every scroll back.

App events describe what the user did. Whether a payment, booking or request **succeeded** is taken from backend
records, never from these events.

## Push notifications

- Send `push_received`, `push_open`, `push_click` and `push_dismiss` with `content_type: "notification"` and the
  payload's `notification_id`. Push results are built from these events.
- A push sent for a campaign also carries `campaign_id` in its data. Send it as the event's `campaign_id`, also on
  later actions that the push led to.
- Let users turn marketing pushes off, and report whether the phone allows notifications, through
  [push preferences](segments-and-campaigns.md#push-preferences-mobile-apps).

## Events the backend records itself

None. Only the events the apps send are stored. (The package can also record `content_opened` and a log of every
API call; that is switched off in this application, `ENGAGEMENT_TRACK_USAGE=false`.)

## Lookups: what the apps may send

The query `analyticsLookups` returns the values `trackEvents` accepts, read from the server's event catalog, so the
apps never need a hard coded copy. It needs no sign-in.

```graphql
{
  analyticsLookups {
    platforms sections actions content_types allow_guests
    limits { max_batch max_payload_kb max_age_days max_future_minutes max_properties }
    events { name section action takes_content content_types any_content_type content_id_required required_fields }
  }
}
```

| Field | Meaning |
|---|---|
| `events` | every event name with its `section` and `action` |
| `takes_content` | the event may carry `content_type` and `content_id` |
| `content_types` | the accepted `content_type` values (empty with `any_content_type: true` means any value) |
| `content_id_required` | `content_id` must be sent |
| `required_fields` | other fields that must be sent, for example `screen_name` |
| `limits` | batch size, payload size, how old an event may be |

Apps should read it at start and cache it (for example a day). An event name not in the list will be rejected.
