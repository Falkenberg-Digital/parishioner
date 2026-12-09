# Calendar feeds

Interface `INT-CAL`, version 1. Routes, versions and shape fingerprints:
[surface.json](surface.json) (gate D4,
ADR-0105, ADR-0106).

## Purpose

A calendar application subscribes to a saved list and shows its bookings (INT-CAL-002, ADR-0102). A
single booking can also be downloaded as one event from its page (INT-CAL-001).

## Authentication

A feed address carries a random token of its own, issued to a signed-in account for one list and one
format. The token is checked on every request: a revoked or expired address answers nothing at once.
The single-booking file needs a session.

## Inputs

| Path                                   | Answer                                                                    |
| -------------------------------------- | ------------------------------------------------------------------------- |
| `GET /feeds/{token}.ics`               | The list as a calendar, in the format chosen when the address was issued. |
| `GET /bookings/{booking}/calendar.ics` | One booking the signed-in account may read.                               |

The formats are standard, internal, short public, Outlook-compatible, occupancy plan and occupancy
plan with default times (INT-CAL-003 to INT-CAL-009).

## Outputs

iCalendar (RFC 5545), `text/calendar` in UTF-8, times in the tenant's time zone with its definition.
Which properties each format writes is pinned by the fingerprint in [surface.json](surface.json): the
property names of each component across all formats. Fields the account behind the token may not
read are left out.

## Limits

A budget per feed address and one for all feeds of the tenant. The calendar behind an address is
computed at most once per refresh interval, which the tenant sets; answers carry `ETag` and
`Cache-Control: private` with that interval, and a matching `If-None-Match` gets `304`.

## Errors

| Status | When                                                                                                  |
| ------ | ----------------------------------------------------------------------------------------------------- |
| `404`  | The token is unknown, revoked or expired, or its list is gone; every such token gets the same answer. |
| `429`  | A budget is spent; `Retry-After` gives the seconds to wait. The token stays valid.                    |

## Versions

The format is version 1. Any change to its shape needs a new version, published under a new address
scheme: an added property as well as a removed one or one whose meaning changes. The change records
the new fingerprint in [surface.json](surface.json). A version stays served for
three months after its successor is published. Gate D4 fails a changed shape without a higher
version in [surface.json](surface.json).
