# ProjektWerk mobile API contract

Contract version: 1

The routes a mobile client uses. They are the same routes as the web UI; this
document is the promise that they keep their shape. A breaking change raises
the contract version (also reported by the capabilities, see below) and keeps
the old behaviour for at least one release.

Base URL: `https://<host>/index.php/apps/projektwerk`. All bodies are JSON,
field names are camelCase, timestamps are ISO 8601 with offset.

## Authentication

- Sign in with Nextcloud Login Flow v2 and keep the resulting **app password**
  in the device keychain. Every request uses HTTP Basic auth with the login
  name and the app password.
- Every request must send `OCS-APIRequest: true`. Without it Nextcloud answers
  `412` (its CSRF protection); the app routes are not OCS routes, the header is
  only the switch that lets a non-browser client past that check.
- Send `Accept: application/json`. Send `Content-Type: application/json` on
  writes.
- On sign-out, revoke the app password (`DELETE /ocs/v2.php/core/apppassword`).
- A guest account (customer account of the Guests app) can create an app
  password and use every route below, provided the instance has put
  `projektwerk` on the Guests app whitelist. Without that, every route answered
  `500` with an HTML page in the test setup (Guests 4.10.1); a client treats a
  non-JSON answer as "app not enabled for guests". Nextcloud also accepts the
  account password over Basic auth; the app password is the rule for the app,
  not a server restriction.

## Capabilities

`GET /ocs/v1.php/cloud/capabilities?format=json`, key `projektwerk`:

```json
{
  "version": "0.9.0",
  "api": { "version": 1 },
  "features": ["tasks.paging", "tasks.filter", "search", "attachments.download", "unread", "mobile_subscription", "moderation"],
  "account": { "guest": false }
}
```

`features` lists what this server offers; a client gates on a key being in the
list and treats an unknown key as ignorable. A server that does not list the app
at all is an older one: the client stays usable and lets the server answer.
There is no licence or switch in the capabilities. A request without a session
gets no `projektwerk` key at all (the capabilities are for signed-in accounts
only); `account` is absent in the defensive case that a session user is missing.

## Routes

Visibility is decided by the server for every route: a ticket the signed-in
person may not see answers `404`, the same as a ticket that does not exist.
Comments, steps and attachments follow their ticket.

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/boards` | Boards the person is a member of, with `viewerRole` (`internal`/`external`) |
| GET | `/api/v1/boards/{boardId}` | One board with `members` and `columns` |
| GET | `/api/v1/tasks` | My tasks across all boards, paged (below) |
| GET | `/api/v1/search` | Search tickets by title, description or number (below) |
| GET | `/api/v1/unread` | Number of tickets that are new or changed since the person looked (below) |
| GET | `/api/v1/license/status` | The person's own mobile release state (below) |
| POST | `/api/v1/license/store/binding` | The person's seat binding for a store purchase (below) |
| POST | `/api/v1/license/store/refresh` | Fetch the seat token, then answer like `status` (below) |
| GET | `/api/v1/boards/{boardId}/tickets/{ticketId}` | Ticket with `comments`, `steps`, `attachments`, `links`, `collaborators`, `dependsOn`, `neededBy`, `hidden` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/read` | Mark the ticket as seen; `204` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/move` | Move to a column; body `version`, `targetColumnId`, optional `beforeId`/`afterId` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/comments` | Add a comment; body `body` |
| PATCH | `/api/v1/boards/{boardId}/steps/{stepId}` | Change a step; `{"done": true}` ticks it |
| GET | `/api/v1/boards/{boardId}/attachments/{attachmentId}/download` | The attachment's bytes (below) |
| POST | `/api/v1/boards/{boardId}/reports` | Report a ticket, comment, attachment or person (below) |
| GET | `/api/v1/blocks` | The people this person has blocked (below) |
| POST | `/api/v1/blocks` | Block a person; body `userId` |
| DELETE | `/api/v1/blocks` | Unblock a person; body `userId` |

### Tasks

`GET /api/v1/tasks` without parameters returns everything, as before. With
parameters:

| Parameter | Meaning |
|---|---|
| `limit` | Page size, 1 to 100 (larger values are reduced to 100) |
| `offset` | Items to skip, default 0 |
| `boardId` | Only this board. A board the person is not a member of gives empty lists, never `404` |
| `includeClosed` | `true` adds closed tickets, default `false` |

Response: `tickets` (responsible or collaborating), `stepTickets` (tickets with a
step assigned to me), `steps` (my open steps of the tickets on this page),
`boards` and `page`:

```json
{ "page": { "tickets": { "total": 7, "offset": 0, "limit": 20, "hasMore": false },
            "stepTickets": { "total": 2, "offset": 0, "limit": 20, "hasMore": false } } }
```

`limit` and `offset` apply to `tickets` and `stepTickets` separately; a client
asks for the next page while either `hasMore` is true. `boards` is an object
keyed by board id; with no boards it is an empty array `[]`.

Deviation from the list convention of the other WerkWolke apps (bare array plus
`X-Total-Count`): `/tasks` is an existing route that the web UI reads as one
object with several lists, so it keeps its shape and reports the totals in `page`.

### Search

`GET /api/v1/search?q=...`: `q` 1 to 200 characters (else `400`), optional
`boardId` (`404` for a board the person is not a member of), `projectId`,
`includeClosed` (default `true`), `limit` (default 25, at most 100), `offset`.

The answer is a bare JSON array, the same shape the other WerkWolke apps use for
lists; the number of all matches (not only this page) is in the `X-Total-Count`
header, and it counts only tickets the person may see.

```json
[ { "id": 1, "number": 1, "title": "...", "boardId": 1, "boardTitle": "...", "projectId": 1,
    "columnId": 1, "columnTitle": "...", "visibility": "public", "status": "open",
    "snippet": "...", "updatedAt": "2026-12-15T09:42:46+00:00" } ]
```

`status` is `open`, `done` or `discarded`.

### Unread

`GET /api/v1/unread` counts open tickets the person can see that are new to
them or changed by someone else since they last opened them (the dot on the
ticket card). Own changes do not count.

```json
{ "tickets": 3, "boards": [ { "boardId": 1, "count": 2 }, { "boardId": 4, "count": 1 } ] }
```

The bell is Nextcloud's own: list with
`GET /ocs/v2.php/apps/notifications/api/v2/notifications`, the length of the
list is the count. Guests can read it too. The server resolves each entry at
display time, so a ticket that became hidden disappears from the bell.

### Mobile release (`mobile_subscription`)

Open to every signed-in person, not only admins; the admin licence routes under
`/api/v1/admin/license` are unchanged. A client that does not find the feature
`mobile_subscription` talks to an older server app and shows "please update the
server app".

`GET /api/v1/license/status` answers `{ "mobile": { ... } }` from stored state
only: it never calls the licence server and never answers with a server error.
On an inner error `mobile` still comes with `state: "unreachable"`, `access:
false`, `canPurchase: false`.

```json
{ "mobile": { "contract": 1, "access": true, "state": "trial", "via": "store", "until": "2026-12-30T10:00:00Z",
              "billingIssue": false, "storeActive": true, "canPurchase": false, "refreshDue": false } }
```

`state` is one of `werkplus` (company licence), `store`, `trial`, `guest`,
`none` (locked, purchase page) or `unreachable` (last confirmed state for at
most 7 days, never a purchase page). `guest` is free and never offers a
purchase; there is no `existing` state in ProjektWerk. `canPurchase` is true
only for `none` and for `trial` through the Nextcloud.

`POST /api/v1/license/store/binding` answers `{ "binding": "<uuid>" }`, asking
the licence server every time. Guests get `403` `GUEST_NOT_ALLOWED`. Failures
carry only `code`: `429` `RATE_LIMITED`, `409` `SEAT_MOVED`, `503` for the rest
(`SEAT_STORE_UNREADABLE` when a stored value has a format this version does not
know; `occ projektwerk:seat:reset <user>` starts that person again).

`POST /api/v1/license/store/refresh` fetches the seat token first (waiting at
most 5 seconds for the licence server) and then answers like `status`. If
nothing was confirmed and the result would be `none`, it answers `unreachable`
with `refreshDue: true` instead. Both POST routes are limited to 10 calls per
person and minute.

A seat belongs to one person, one Nextcloud and this app; it unlocks the mobile
app and nothing in the browser.

### Attachment download

`GET .../attachments/{attachmentId}/download` streams the file. The server
checks that the ticket is visible and then that the person's own Nextcloud file
tree reaches the file and that no share attribute ("view only", "hide
download") forbids the download; if any of these fails, or the file is gone,
the answer is `404` without saying which. The response is always `Content-Disposition: attachment`
with `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`, a
sandboxing `Content-Security-Policy`, and `Content-Length`. `Content-Type` is the
file's, except HTML, SVG and XML files, which are sent as `application/octet-stream`. `409` means the file is locked, retry
shortly. Attachment ids come from the ticket's `attachments`; `missing: true`
there means the file no longer exists.

### Reports and blocked people (`moderation`)

`POST /api/v1/boards/{boardId}/reports` with `targetType` (`ticket`, `comment`,
`attachment`, `user`), `ticketId` (all but `user`), `targetId` (the comment or
attachment), `targetUserId` (`user` only), `reason` (`harassment`, `hate`,
`sexual`, `violence`, `illegal`, `spam`, `other`) and an optional `note` (at most
1000 characters). It answers `201` with `id` and `audience`; reporting the same
thing again while the first report is open returns that report. Own content and
unknown reasons answer `400`, content the person may not see `404`. It works in
archived projects too.

A report stays in this Nextcloud. It goes to the project managers who can see the
ticket themselves and are neither the reported person nor the reporter
(`audience: managers`). If there is no such person, or no longer, it goes to the
Nextcloud administration (`audience: admins`), who see reason, note and people, not
the ticket or its content. Tell the person
before sending that it may go to either.

A reported comment or attachment disappears for the reporter unless the report is
closed as unfounded. A reported ticket stays on the board.

Blocking hides the other person's comments and stops notifications about their
comments and mentions, only for the person who blocks. Tickets, steps and
assignments stay. The blocked person is not told. All three routes answer with the
current list: `[{ "userId", "displayName", "createdAt" }]`. Only members of a
shared project can be blocked (`404` otherwise).

`hidden` in the ticket detail counts what is missing for these reasons:
`{ "comments": 1, "attachments": 0 }`. The counters on the board include it.

An administrator can block words. A comment, ticket title or description, step or
attachment name containing one answers `400` with
`code: "blocked_word"` and an `error` to show as it is.

## Writes

- **Optimistic locking.** Changing a ticket needs its current `version` (from
  the ticket). A stale version answers `409` with `{ "error": "...", "current": { ticket } }`;
  the client shows the current state and lets the person retry.
- **Idempotency.** Creating comments, steps, tickets and attachments accepts an
  `Idempotency-Key` header (8 to 64 characters of `A-Z a-z 0-9 _ -`). A repeat with the
  same key and body returns the first answer; the same key with a different
  body is `422`; an invalid key is `400`. Use one key per user action and keep
  it across retries.
- **Rate limits.** Writes are limited per person and hour (comments 120);
  exceeding answers `429`.
- **Archived boards** are read only: writes answer `423`.

## Errors

| Status | Meaning |
|---|---|
| 400 | Invalid input; `error` explains, `code` names it where the route is new (`invalid_query`, `blocked_word`) |
| 401 | Not signed in or app password revoked: sign out locally |
| 403 | Allowed to see, not allowed to do (e.g. editing someone else's comment) |
| 404 | Not found or not visible; the two are deliberately the same |
| 409 | Version conflict (with `current`) or a locked file |
| 412 | Missing `OCS-APIRequest: true` |
| 422 | Idempotency key reused with a different body |
| 423 | Archived board |
| 429 | Rate limit |
