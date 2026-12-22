# Mobile API — Member ID, Birthdays & Notification Settings
# Shree Sokhda Nagrik Mandal app — API v4.4.4

Base URL: `/api`

All endpoints require the standard auth params (same as every existing API):

| Param | Where | Description |
|---|---|---|
| `token` | query (GET) / body (POST, PUT) | `api_token` from login |
| `user_id` | query / body | logged-in user id |
| `company_id` | query / body | company id from login |

Error format is the same as existing APIs: `{ "status": 4xx/5xx, "message": "..." }`.

---

## 1. Member ID

### 1.1 GET `/api/memberidsettings`
Permission-gated (`memberidsettings.show`). Non-permitted users get `403`.

Response:
```json
{
  "status": 200,
  "data": {
    "prefix": "SNM_",
    "next_number": 1,
    "digits": 2,
    "next_id": "SNM_01",
    "enabled": true
  }
}
```

### 1.2 PUT `/api/memberidsettings`
Permission-gated (`memberidsettings.edit`). Body (all fields optional, send only what changes):

| Field | Rule |
|---|---|
| `prefix` | string, 1–10 chars, letters/numbers/`_`/`-` |
| `next_number` | integer ≥ 1 — **422 if the resulting ID is already used** |
| `digits` | integer 1–6 |
| `enabled` | boolean — `false` = new persons get `member_id = null`, counter is not consumed |

Response: same shape as GET.

### 1.3 `member_id` in person payloads
`member_id` (e.g. `"SNM_01"` or `null`) is now included in:
- login (`auth/login`) and `auth/google` user object
- `GET /api/member`, `GET /api/member/{id}`, `GET /api/member/edit/{id}`
- `GET /api/family`, `GET /api/family/{id}`, `GET /api/family/edit/{id}`
- `GET /api/persons`, `GET /api/loadmemberforkarobari`

### 1.4 Manual `member_id` (admin only)
`POST /api/addfamily`, `PUT /api/updatefamily/{id}`, `PUT` member update accept an
optional `member_id` per person **only from users with the memberidsettings.edit
permission**. From any other user the field is ignored.

- Must be unique in the company → duplicate returns `422 "SNM_15 is already used."`
- Empty/absent → auto-assigned only when `enabled = true`, otherwise `null`
- Existing `member_id` values never change on their own

---

## 2. Birthdays

### 2.1 GET `/api/birthdays/today`
Members whose birthday is **today (Asia/Kolkata)**. 29 Feb birthdays are included
on 28 Feb in non-leap years. Persons with `show_birthday = false` are excluded.
**DOB and age are never returned.**

Response:
```json
{
  "status": 200,
  "data": [
    {
      "family_person_id": 1,
      "family_id": 2,
      "name": "Amit Patel",
      "img": "3/user_12/photo.jpg",
      "mobile": "9876543210"
    }
  ]
}
```
`data` is `[]` when nobody has a birthday today.

### 2.2 Birthday push notifications (server → app)
Daily job at **06:00 IST**, sent once per day (re-runs do not resend).

| Audience | Title | Body | `item_type` | `item_id` |
|---|---|---|---|---|
| All users (except birthday people) — 1 birthday | `🎂 Birthday today` | `Today is Amit Patel's birthday. Wish them!` | `birthday` | `family_person_id` |
| All users — 2+ birthdays | `🎂 3 birthdays today` | `Amit Patel, Priya Shah and 1 more` | `birthday` | `null` |
| The birthday person (if they have an app login) | `🎉 Happy birthday, Amit!` | `Best wishes from Shree Sokhda Nagrik Mandal` | `birthday` | their `family_person_id` |

- Saved in `notifications` → appears in the bell list, even when the user opted out of pushes
- Users with `notify_birthdays = false` get the bell entry but **no push**
- Persons with `show_birthday = false` are not announced at all (no push, not in `/birthdays/today`, no personal wish)

---

## 3. Notification Settings (per login user)

All keys **default to `true`**. `false` = no **push** for that type; the row is
still saved and appears in the bell list.

| Key | Controls pushes for |
|---|---|
| `notify_posts` | new posts |
| `notify_jobs` | new jobs |
| `notify_events` | new events |
| `notify_biodata` | new biodata |
| `notify_policies` | new policies |
| `notify_likes` | likes on the user's own posts/jobs/events |
| `notify_comments` | comments on the user's own posts/jobs/events |
| `notify_meetings` | karobari meeting create/update (karobari members + admins only) |
| `notify_meeting_reminders` | 24h / 4h meeting reminders (karobari members + admins only) |
| `notify_birthdays` | birthday announcements |
| `show_birthday` | `false` = this person is never announced (push, list, `/birthdays/today`) |

Admin-only notifications (new applications, donor approvals) have **no setting —
always pushed**.

### 3.1 GET `/api/user/settings`
```json
{
  "status": 200,
  "data": {
    "notify_posts": true,
    "notify_jobs": true,
    "notify_events": true,
    "notify_biodata": true,
    "notify_policies": true,
    "notify_likes": true,
    "notify_comments": true,
    "notify_meetings": true,
    "notify_meeting_reminders": true,
    "notify_birthdays": true,
    "show_birthday": true
  }
}
```

### 3.2 PUT `/api/user/settings`
Body: any subset of the keys above, each boolean (`true/false`, `1/0` both accepted).
Returns the **complete** settings object (same shape as GET).
Invalid value (non-boolean) → `422`.

---

## 4. Push payload (all notification types)

Expo push `data` object — unchanged shape:

```json
{
  "notification_id": 123,
  "type": "birthday",
  "item_type": "birthday",
  "item_id": 5
}
```

`type` values the app may receive: `post`, `job`, `event`, `biodata`, `policy`,
`like`, `comment`, `karobari_meeting`, `karobari_meeting_edited`,
`karobari_meeting_reminder`, `birthday`, plus any
admin types (`application`, `donor`, …).

**Karobari meeting reminders:** two pushes per meeting — `Karobari meeting
tomorrow` (24h before) and `Karobari meeting in 4 hours` (4h before), each sent
once. A meeting created inside the window skips that reminder; editing the
meeting date/time resets both reminders for the new time.

Navigate on tap using `item_type` + `item_id` (`item_id` may be `null` for
multi-person birthday announcements — open the birthdays list).

---

## 5. Device registration (required for pushes)

Unchanged, but pushes only arrive when a device is registered:

```
POST /api/device/register    { push_token: "ExponentPushToken[...]", platform: "android"|"ios" }
POST /api/device/unregister  { push_token: "ExponentPushToken[...]" }
```

Register after login on a **physical device** (Expo tokens are not issued to
simulators). Re-register on every login and after a logout/login switch.

---

## 6. Location pins (latitude / longitude)

Events, jobs and karobari meetings now accept and return optional map pins:

| Field | Type | Notes |
|-------|------|-------|
| `latitude` | decimal / null | e.g. `23.0225050`, `null` = no pin |
| `longitude` | decimal / null | e.g. `72.5713620` |

**Saving** — send both with `addevent`, `updateevent/{id}` (PUT), `addjob`,
`updatejob/{id}` (PUT), `addkarobarimeeting`, `updatekarobarimeeting/{id}` (PUT)
alongside the existing text location fields (address text stays as-is).
Both are optional. An update that **omits** the keys keeps the saved pin;
to remove a pin send `latitude=` / `longitude=` as **empty values**
(multipart has no `null` — empty is treated as null and clears it).

**Reading** — returned in all list/detail/edit responses (`events.*`,
`jobs.*`, `karobari_meetings.*` rows include both keys, `null` when no pin).

Sample event row:

```json
{
  "id": 12,
  "title": "Annual Function",
  "building_name": "Community Hall",
  "landmark": "Near Temple",
  "area": "Maninagar",
  "latitude": "23.0225050",
  "longitude": "72.5713620"
}
```

---

## 7. Moderator management (admin only)

| Route | Name | Access |
|-------|------|--------|
| `GET /api/moderators` | `moderator.index` | admins only (users.role 1 or 2, checked live per request) |
| `PUT /api/moderator/{user_id}` | `moderator.update` | same |

`GET /api/moderators` — every login-capable user in the company:

```json
{
  "status": 200,
  "moderators": [
    { "user_id": 7, "family_person_id": 42, "name": "Amit Patel",
      "mobile": "9876543210", "can_moderate": true },
    { "user_id": 9, "family_person_id": 58, "name": "Ravi Shah",
      "mobile": "9898989898", "can_moderate": false }
  ]
}
```

`PUT /api/moderator/{user_id}` — body `{ "can_moderate": true }` (or `false`);
returns the updated user:

```json
{ "status": 200, "user": { "user_id": 9, "family_person_id": 58,
    "name": "Ravi Shah", "mobile": "9898989898", "can_moderate": true } }
```

Non-admins get HTTP 403. `can_moderate` is checked live on every delete, so
switching it off removes delete access immediately — no re-login needed.

---

## 8. Content reporting

| Route | Name | Access |
|-------|------|--------|
| `POST /api/report` | `report.store` | any logged-in member |
| `GET /api/reports?status=pending` | `report.index` | admins + moderators |
| `PUT /api/report/{type}/{item_id}` | `report.resolve` | admins + moderators |

`POST report` body:

```json
{ "type": "post|job|event|comment", "item_id": 12, "reason": "spam",
  "details": "optional", "parent_type": "post|job|event" }
```

`parent_type` is required only for `type: "comment"`. One report per user per
item — a duplicate returns status `409`. New reports push + bell-notify all
admins and moderators; the reporter's identity is never exposed in `GET
reports`.

`GET reports` returns one row per reported item:

```json
{ "status": 200, "reports": [
  { "type": "post", "item_id": 12, "parent_type": null, "parent_id": null,
    "text": "post text…", "author": "Amit Patel", "report_count": 3,
    "reasons": ["spam", "abuse"], "latest_report_at": "2026-12-22 10:30:00" } ] }
```

`PUT report/{type}/{item_id}` body `{ "action": "delete" }` or
`{ "action": "keep" }` — `delete` soft-deletes the item, both mark all its
reports `resolved`. For `type: "comment"` also send `parent_type`.

## 9. Blocking

| Route | Name |
|-------|------|
| `POST /api/block/{user_id}` | `block.store` |
| `DELETE /api/block/{user_id}` | `block.destroy` |
| `GET /api/blocked` | `block.index` |

Blocking an admin returns 403 ("Admins cannot be blocked"). `GET blocked`:

```json
{ "status": 200, "blocked": [
  { "user_id": 9, "family_person_id": 58, "name": "Ravi Shah",
    "photo": "uploads/…", "blocked_at": "2026-12-22 10:35:00" } ] }
```

Once blocked, post/job/event/comment lists, details, like+comment counts and
notifications hide the other member's content in **both directions**. Admins
and moderators see everything.

## 10. App config (map endpoints)

```
GET /api/app-config   →   { "status": 200, "config": {
  "map_tile_url": "https://tile.openstreetmap.org/{z}/{x}/{y}.png",
  "address_lookup_url": "https://nominatim.openstreetmap.org/reverse" } }
```

Fetch at startup; values are server-configurable (`config/mobile.php` /
`MAP_TILE_URL`, `ADDRESS_LOOKUP_URL` env keys) without an app update.
