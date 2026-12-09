# Token pages

Pages opened without a sign-in by an address that carries a token: the info monitor (FR-PUB-059,
ADR-0101) and the personal page (FR-LST-076, ADR-0084). Version 1. Routes and versions:
[surface.json](surface.json) (gate D4,
ADR-0105, ADR-0106).

## Purpose

An info monitor in a parish building shows the coming bookings of one saved list. A person without an
account of their own sees their assignments on a personal page.

## Authentication

A random token in the address, issued by a signed-in user, revocable and limited in time and scope.
It carries no personal data (FR-USR-026, FR-USR-027).

## Inputs

| Path                    | Page                                                                         |
| ----------------------- | ---------------------------------------------------------------------------- |
| `GET /monitor/{token}`  | The bookings of the monitor's list that have not ended, in the list's order. |
| `GET /personal/{token}` | The person's own assignments, read-only.                                     |

## Outputs

An HTML page of the application. The monitor shows only the fields the website shows; the personal
page only the person's own assignments (FR-LST-077). Neither page can change anything.

## Limits

Requests are limited per client address (30 a minute). The monitor refreshes itself.

## Errors

| Status | When                                                                           |
| ------ | ------------------------------------------------------------------------------ |
| `404`  | The token is unknown, revoked or expired; every such token gets the same page. |
| `429`  | Too many requests from one address.                                            |

## Versions

The pages are version 1. Their content may grow within a version; an address that stops working or
a page that loses content needs a new version, and a version stays served for three months after
its successor is published.
