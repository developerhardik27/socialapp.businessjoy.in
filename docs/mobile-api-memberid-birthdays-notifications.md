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

---

# API change list 1 (22 Dec 2026)

## 1. Single family-person update

```
PUT /api/updatefamilyperson/{family_person_id}
```

| Caller | Can edit | Notes |
|--------|----------|-------|
| admin (role 1/2) | anyone, all fields | only admins may send `member_id`, `lifetime_member_no`, `receipt_number` |
| family head (`main_family_member=1`) | all members of own family | on their OWN record these are locked: `member_id`, `first_name`, `last_name`, `surname`, `relationship_id`, `shakh_id`, `gender`, `dob`, `age` |
| normal member | anyone in own family **except the head** | |

`updatefamily` stays admin-only. All fields optional — send only what changes.
New optional field: `blood_type` (`A+ A- B+ B- AB+ AB- O+ O-`).

```json
{ "status": 200, "data": {
  "id": 42, "family_id": 7, "first_name": "Hardik", "last_name": "M",
  "surname": "Patel", "full_name": "Hardik M Patel", "main_family_member": 0,
  "relationship_id": 3, "member_id": "SNM_12", "shakh_id": 1, "shakh": "Shakh 1",
  "gender": "male", "dob": "1995-06-01", "age": 31, "blood_type": "B+",
  "work_type": "farmer", "email": "h@x.com", "mobile": "98...",
  "img": "1/user_9/photo.jpg", "image_url": "http://.../uploads/1/user_9/photo.jpg" } }
```

## 2. Karobari meeting permissions

- **View** (`karobarimeeting`, `karobarimeeting/{id}`, `karobarimeeting/attendance`, `attendanceindex`, `showattendance/{id}`, `loadkarobarimember`, `loadmettings`): karobari members, `can_moderate` users, admins.
- **Write** (add/edit/delete meeting, `addattendance`, `updateAttendance`, `editAttendance`, `deleteAttendance`): `can_moderate` + admins **only** — karobari members can no longer write.
- Checks read `kraobari_member` and `users.can_moderate` live each request.

## 3. Meeting notifications

New-meeting, meeting-updated, 24 h and 4 h reminders now go **only to karobari members** (users whose `family_person_id` is in `kraobari_member`). Admins/other users are not notified unless they are karobari members. Per-user notification settings still apply.

## 4. `blood_type` (new optional field)

Allowed: `A+ A- B+ B- AB+ AB- O+ O-`. Accepted by `addfamily`, `updatefamily`,
`updatemember`, `updatefamilyperson`. Returned in `persons`, `member`,
`family/{id}`, `family/edit/{id}` — same object, new key. Example person row:

```json
{ "id": 42, "first_name": "Hardik", ..., "blood_type": "B+" }
```

## 5. `receipt_number` in `persons` + `member`

`GET /api/persons` now attaches `receipt_number` and `lifetime_member_no` from
`members` for each person (null when the person has no member row):

```json
{ "status": 200, "data": [ { "id": 42, "full_name": "Hardik M Patel",
  "receipt_number": "RC-102", "lifetime_member_no": "LM-7", ... } ] }
```

`GET /api/member` already returns `receipt_number` via `members.*` — unchanged.

## 6. `work_type=farmer`

All endpoints validating work_type now accept `farmer` in addition to
`job business homemaker retired student none`.

## 7. Application types master (`id`, `name`, `max_amount`)

| Route | Access |
|-------|--------|
| `GET /api/type?page=application` | everyone — each row has `id`, `name`, `max_amount` (null = no limit) |
| `POST /api/applicationtype/add` `{name, max_amount?}` | admin |
| `PUT /api/applicationtype/update/{id}` `{name?, max_amount?}` | admin (send `max_amount:""` to clear the limit) |
| `PUT /api/applicationtype/delete/{id}` | admin (soft delete) |

```json
{ "status": 200, "types": [ { "id": 4, "name": "medical", "max_amount": "50000.00" },
                            { "id": 5, "name": "education", "max_amount": null } ] }
```

`addapplication` / `updateapplication` reject amounts above the limit:

```json
{ "status": 422, "message": "Amount exceeds the maximum limit of 50000.00 for medical applications." }
```

## 8. Donation type `category`

`regular` | `jamanvar`. Existing rows migrated to `regular`. Returned by
`GET /api/donationTypes` and `GET /api/donestiontype`; accepted by
`adddonestiontype` / `updatedonestiontype/{id}` (optional, defaults `regular`).

```json
{ "status": 200, "data": [ { "id": 1, "name": "Jamanvar", "category": "jamanvar" } ] }
```

## 9. Biodata

`GET /api/biodata` returns all biodata to every logged-in member (no own-only filter).

## 10. Shakh rename

`PUT /api/shakh/{id}` `{name}` — **renames** the shakh, updates
`family_person.shakh` for all linked members (admin only, duplicate-name check).
`PUT /api/shakh/delete/{id}` — soft delete, clears `shakh_id` on members.

```json
{ "status": 200, "data": { "id": 1, "name": "New Shakh Name", "is_deleted": 0 } }
```

---

## Note for the mobile team (22 Dec 2026)

- **New endpoint** `PUT /api/updatefamilyperson/{family_person_id}` — updates one
  person only, returns the updated person. Member → anyone in own family except
  the head. Head → all members of own family, but on their OWN record
  `member_id`, `first_name`, `last_name`, `surname`, `relationship_id`,
  `shakh_id`, `gender`, `dob`, `age` are locked. `member_id`,
  `lifetime_member_no`, `receipt_number` → admin only. Send only changed fields.
- **Karobari meetings (IMPORTANT)** — normal members now get
  `You are Unauthorized` on all meeting/attendance endpoints; hide the meetings
  section for them. View = karobari members, moderators, admins. Write =
  moderators and admins only (karobari members can no longer write).
- **Meeting notifications** go to karobari members only — no app change needed.
- **`blood_type`** — optional, `A+ A- B+ B- AB+ AB- O+ O-`. Accepted in
  `addfamily`, `updatefamily`, `updatemember`, `updatefamilyperson`; returned in
  `persons`, `member`, `family/{id}`, `family/edit/{id}`.
- **`receipt_number`** — now returned in `GET persons` (null when no member row)
  and already present in `GET member`. Use it for member search.
- **`work_type=farmer`** — new accepted value.
- **Application types have `max_amount`** — `GET /api/type?page=application`
  returns `id`, `name`, `max_amount` (null = no limit). Validate `amount`
  against it in the app; the server rejects over-limit submissions with
  `422 "Amount exceeds the maximum limit of X for Y applications."`
- **Donation types have `category`** — `regular` | `jamanvar` (existing types
  are `regular`). Returned in `donationTypes` and `donestiontype`.
- **Biodata** — `GET biodata` returns all biodata to every member.
- **Shakh rename** — `PUT /api/shakh/{id}` `{name}` renames and keeps members
  linked. Delete is a separate route: `PUT /api/shakh/delete/{id}`. If
  `PUT shakh/{id}` was deleting for you, that was the old build — deploy first.

---

## API change list 2 — grandfather_name, full name, email rule, moderator events (23 Dec 2026)

**`grandfather_name`** — new optional `family_person` field, **men only**
(server clears it for non-male records). A tenant migration adds the column.

- Accepted in: `addfamily`, `updatefamily`, `updatemember`,
  `PUT updatefamilyperson/{id}`.
- Returned in: `persons`, `member`, `loadkarobarimember`, `family/{id}`,
  `family/edit/{id}`.
- On the head's own record it is locked (server ignores it), same as
  `first_name`/`surname`.
- Validation: `nullable|string|max:255`.

**Full name format (men)** — `first_name + last_name (father) +
grandfather_name + surname`. `full_name` is already stored/returned this way —
women's names are unchanged. No app-side change needed; just display
`full_name`.

**`updatefamilyperson` email rule** — only the person themselves or an admin
can change `email`. If a family head edits another member and sends `email`,
the server ignores it.

**Moderator events** — `can_moderate` users may `POST /api/events` even if not
karobari members. Edit/delete of an event is allowed only for its creator or
an admin (`403 You are Unauthorized` otherwise).

**Review account** — content created by `REVIEW_ACCOUNT_EMAILS` accounts is
hidden from normal members (posts, events, jobs, biodata, persons, member,
family lists). The review account sees only its own sample data.

---

## API change list 3 — testing fixes + willing_to_donate (24 Dec 2026)

**`willing_to_donate`** — optional `family_person` field, values `1` / `0` /
`null` (empty clears it). Accepted in `addfamily`, `updatefamily`,
`updatemember`, `updatefamilyperson`; returned in `persons`, `member`,
`loadkarobarimember`, `family/{id}`, `family/edit/{id}`.

**Help applications** — every logged-in member can `POST addapplication` for a
person in their own family (the rp add flag is only needed for other
families). `status` sent by the app is ignored — always saved as `pending`.
Amount over the type's `max_amount` returns 422.

**Events** — admins + moderators (`can_moderate`): create, edit, delete ANY
event. Karobari members: create + edit/delete only their own. `created_by`
never changes on edit.

**Policies** — moderators can `addpolicy`, `editpolicy`, `updatepolicy`
without the rp flag. `deletepolicy` = karobari members + admins.

**Family head edits** — every member can edit everyone in their own family
including the head. On a head's record these fields are admin-only for
everyone: `member_id, first_name, last_name, grandfather_name, surname,
relationship_id, shakh_id, gender, dob, age`. Email still self-or-admin only.

**`receipt_number` / `lifetime_member_no`** — saving either on a person with
no `members` row now creates the row (previously returned success but saved
nothing). Returned in `persons`, `member`, `loadkarobarimember`.

**Karobari meeting notifications** — new meeting, changes, 24h/4h reminders
now go to karobari members + moderators + admins (each person once, their own
notification settings still respected). Normal members get nothing.

**`loadkarobarimember`** — now returns `grandfather_name`, `blood_type`,
`receipt_number`, `willing_to_donate` per member.

---

## First-login setup + password flows (API change list 4)

**Login reply** — `data.user` now carries `must_setup_login` and
`must_change_password` (both booleans). While `must_setup_login` is set only
the setup APIs, `GET /state`, `GET /city`, `GET /shakh` and `POST
/auth/logout` work — everything else returns `403 {"must_setup_login":true}`.
While `must_change_password` is set only `POST /user/changepassword/{id}` and
logout work. Google login is refused for both.

**Setup (needs token):**

| Step | API | Body |
|------|-----|------|
| a | `POST /api/setup/send-email-code` | `email` |
| b | `POST /api/setup/verify-email-code` | `email`, `code` (6 digits) |
| c | `POST /api/setup/complete` | `email`, `code`, `password`, `state_id`, `city_id`, `dob`, `gender`, `shakh_id` |

Codes last 10 minutes, max 5 wrong tries. `complete` saves dob/gender/shakh
only when the person has none, clears all sessions — log in again with the
new email. Email already in use → 422.

**Head adds member:** `POST /api/family/addmember` — head only (own
family). Body: `first_name`, `last_name` (father), `grandfather_name`,
`surname`, `relationship_id`, `mobile`, `password` (first password),
optional `email` (default `<mobile>@gmail.com`), `dob`, `gender`,
`shakh_id`, `blood_type`, `work_type`, `willing_to_donate`. The new login
gets `must_change_password = true`.

**Forgot password with a code (all users, no token):**

| Step | API | Body |
|------|-----|------|
| 1 | `POST /api/auth/forgot-password-code` | `email` |
| 2 | `POST /api/auth/verify-reset-code` | `email`, `code` |
| 3 | `POST /api/auth/reset-password-code` | `email`, `code`, `password` |

**Email rule:** only an admin, a moderator or the family head can change an
email (head/moderator only inside their own family). Karobari and regular
members cannot — not even their own. Sending the saved email again is
accepted (profile-photo uploads send it).

**Head fill-once:** `dob`, `gender`, `shakh` may be filled once on the
head's own record while empty; afterwards admin-only.

**Hidden until setup:** heads with `must_setup_login` don't appear in
`persons`, `member`, `family`, `loadmemberforkarobari`,
`loadkarobarimember` or `birthdays/today` — only admins see them.

**`POST /user/changepassword/{id}`** — works for normal members, but only
for their own `id` (admins may change any). Clears `must_change_password`.
