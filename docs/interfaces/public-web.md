# Public web output

Interface `INT-WEB`, version 1. Routes, versions and shape fingerprints:
[surface.json](surface.json) (gate D4,
ADR-0105, ADR-0106).

## Purpose

The tenant's website reads the published bookings, posts, areas and the home page from here and
renders them itself (ADR-0100). Only fields marked for publication leave the system: no internal
identifier, remark, audit field or contact data (INT-WEB-003, INT-WEB-009 to INT-WEB-011).

## Authentication

None. Access is limited instead by the tenant's allowed origins (cross-origin requests from other
sites get no `Access-Control-Allow-Origin`) and by rate limits (INT-WEB-012 to INT-WEB-014).

## Inputs

All requests are `GET` or `HEAD` under `/public/v1/`. Records are addressed by public identifiers of
20 letters and digits, never by internal numbers.

| Path                                        | Answer                                                                                                                                  |
| ------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `areas`                                     | The active publication areas with layer and parent.                                                                                     |
| `areas/{area}/bookings?from=&until=`        | The published bookings of the area and its sub-areas between two days (`YYYY-MM-DD`); by default from now for a year, at most 731 days. |
| `areas/{area}/posts`                        | The published posts of the area and its sub-areas.                                                                                      |
| `bookings/{booking}`                        | One published booking.                                                                                                                  |
| `bookings/{booking}/documents/{document}`   | An external document of a published booking.                                                                                            |
| `home`                                      | The home page: its fixed positions and the further posts.                                                                               |
| `posts/{post}`                              | One published post with its blocks.                                                                                                     |
| `posts/{post}/files/{file}`                 | A file of a published post.                                                                                                             |
| `posts/{post}/images/{file}/{480,960,1600}` | An image of a published post in one of three widths.                                                                                    |

## Outputs

JSON in UTF-8 with the record under `data`. Times are ISO 8601 with the tenant's offset; addresses
are absolute. Raw HTML blocks are delivered apart, under `untrustedHtml`, for the website to
sanitise (INT-WEB-016). Files are served with their media type. Every answer carries `ETag` and
`Cache-Control: public` with a short lifetime; a conditional request with a matching `If-None-Match`
gets `304`.

Editors see the same fields before a record is published through the preview of a booking or post in
the staff application (FR-PUB-050, INT-WEB-007).

## Limits

A budget per client address and one for the whole tenant, both set by the tenant's administrator. A
change becomes visible at the next request; a time boundary, such as the end of a post's period,
within twice the cache lifetime.

## Errors

| Status | When                                                                        |
| ------ | --------------------------------------------------------------------------- |
| `400`  | The period of `from` and `until` is not valid (`period_not_valid`).         |
| `404`  | The identifier names no published record, or the file is not part of one.   |
| `405`  | Any method other than `GET`, `HEAD` or `OPTIONS`; the answer lists `Allow`. |
| `429`  | A budget is spent; `Retry-After` gives the seconds to wait.                 |

Error bodies are JSON: `{"error": "<code>"}`.

## Versions

The version is part of the path (`/public/v1/`). Any change to the shape needs a new version: an added
field as well as a removed or renamed one, or a changed type (INT-WEB-008). The change records the new
fingerprint in [surface.json](surface.json). A version stays served for
three months after its successor is published. Gate D4 fails a changed shape without a higher
version in [surface.json](surface.json).
