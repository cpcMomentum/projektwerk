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
  "features": { "tasks.paging": true, "tasks.filter": true, "search": true, "attachments.download": true, "unread": true },
  "mobile": { "enabled": true },
  "account": { "guest": false }
}
```

A client treats a missing key as allowed and a present `false` as not offered.
`mobile.enabled` is reserved for a server-side switch; in contract version 1 it
is always `true`. A client still reads it, so that a later `false` shows a
"not available for this account" state instead of data. A request without a
session gets no `projektwerk` key at all (the capabilities are for signed-in
accounts only); `account` is absent in the defensive case that a session user
is missing.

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
| GET | `/api/v1/boards/{boardId}/tickets/{ticketId}` | Ticket with `comments`, `steps`, `attachments`, `links`, `collaborators`, `dependsOn`, `neededBy` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/read` | Mark the ticket as seen; `204` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/move` | Move to a column; body `version`, `targetColumnId`, optional `beforeId`/`afterId` |
| POST | `/api/v1/boards/{boardId}/tickets/{ticketId}/comments` | Add a comment; body `body` |
| PATCH | `/api/v1/boards/{boardId}/steps/{stepId}` | Change a step; `{"done": true}` ticks it |
| GET | `/api/v1/boards/{boardId}/attachments/{attachmentId}/download` | The attachment's bytes (below) |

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
| 400 | Invalid input; `error` explains, `code` names it where the route is new (`invalid_query`) |
| 401 | Not signed in or app password revoked: sign out locally |
| 403 | Allowed to see, not allowed to do (e.g. editing someone else's comment) |
| 404 | Not found or not visible; the two are deliberately the same |
| 409 | Version conflict (with `current`) or a locked file |
| 412 | Missing `OCS-APIRequest: true` |
| 422 | Idempotency key reused with a different body |
| 423 | Archived board |
| 429 | Rate limit |
