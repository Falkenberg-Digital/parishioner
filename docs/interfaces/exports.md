# File exports

Interface `INT-EXP`, version 1. Routes and versions: [surface.json](surface.json) (gate D4,
ADR-0105, ADR-0106).

## Purpose

A signed-in user takes data out of the system as a file: a list as PDF, CSV or Excel, a calendar
period, the year overview, a staff group's absences, a booking's print view and the audit trail
(ADR-0103).

## Authentication

A session of the staff application. Every export shows only what the account may read, field by
field: contact data, internal remarks and people's details are left out without the permission
(INT-EXP-019, NFR-PRIV-019).

## Inputs

| Route                           | File                                                                                           |
| ------------------------------- | ---------------------------------------------------------------------------------------------- |
| `POST /lists/{list}/export`     | A list as PDF, CSV or XLSX with the options of an export profile (INT-EXP-001 to INT-EXP-015). |
| `GET /exports/{file}`           | A large export that was made in the background (INT-EXP-020).                                  |
| `GET /calendar/file`            | A calendar period in the account's default export format.                                      |
| `GET /calendar/year.pdf`        | The year overview (INT-EXP-016).                                                               |
| `GET /absences/file`            | A staff group's absences (INT-EXP-018).                                                        |
| `GET /bookings/{booking}/print` | A booking's print view (INT-EXP-017).                                                          |
| `GET /admin/audit/export`       | The tenant's audit trail as CSV, for administrators (NFR-SEC-039).                             |

## Outputs

PDF, CSV (UTF-8 with commas, or for spreadsheets UTF-16LE with a byte order mark and tabs) or XLSX, as the export profile or the request chooses. A
CSV holds every column of the list and writes symbols as text (INT-EXP-011 to INT-EXP-013). The file
name names the list or period and the date.

## Limits

A list of up to 2,000 rows is answered at once; a larger one runs as a background job, and the user
finds the file under Exports when it is ready (INT-EXP-020). Above the cap the export is refused.

## Errors

| Status | When                                                                                |
| ------ | ----------------------------------------------------------------------------------- |
| `403`  | The account may not read the list, the calendar or the audit trail.                 |
| `404`  | The list, booking or background file does not exist, or belongs to another account. |
| `422`  | The options are not valid, or the list is over the cap; the form names the field.   |

## Versions

The columns of a file follow the list or profile the user chose, so a file has no shape of its own
beyond that. The routes are version 1. A route that is removed or changes what it answers needs a new
version, and a version stays served for three months after its successor is published.
