# File exports

The formats the platform writes (ADR-0103). Every file names the tenant's data only, and every
export writes the audit record `exports.created` without any exported value.

## Lists, calendar periods and absences

| Format            | Encoding                        | Separator | Notes                                                                                    |
| ----------------- | ------------------------------- | --------- | ---------------------------------------------------------------------------------------- |
| `csv`             | UTF-8, no byte order mark       | comma     | Values in the reader's locale; a value that a spreadsheet would run is prefixed with `'` |
| `csv_spreadsheet` | UTF-16LE with a byte order mark | tab       | For spreadsheet programs that guess the encoding                                         |
| `xlsx`            | Office Open XML, one sheet      |           | Dates, times and durations are typed cells                                               |
| `pdf`             | PDF 1.7, DejaVu Sans as subsets |           | Header repeated on each page; columns that do not fit named                              |

The first line of a CSV is a note on what the file holds, then the headings, then one line per
row; a closing note says when fields were left out for the reader.

## What can be exported

| From                     | Address                                    | Formats             | Holds                                                     |
| ------------------------ | ------------------------------------------ | ------------------- | --------------------------------------------------------- |
| A saved list             | `/lists/{list}/export` (a form)            | all four            | The result view; large files in the background            |
| A calendar view          | `/calendar/file?view=…&format=…`           | all four            | The bookings of the displayed period; refused when none   |
| The year view            | `/calendar/year.pdf`                       | `pdf`               | Twelve month columns, bookings or counts, holidays        |
| A staff group's absences | `/absences/file?group=…&month=…` or `year` | `pdf`, `csv`        | One line per range the reader may read, cut to the period |
| A booking                | `/bookings/{booking}/print`                | the browser's print | The public fields on A4, A5 or Letter                     |

An export profile (settings, _Export profiles_) can keep the options of a file export: format,
columns, a row limit, paper, orientation and the display options. Choosing it on the export form
fills the form; the default profile fills it at first, and gives a calendar export the format and
paper its address leaves open.

## Audit trail

`GET /admin/audit/export` gives the tenant administrator the tenant's audit records of the filter
on the audit page (account, action, period) as a CSV file (NFR-SEC-039): UTF-8, comma separated,
quoted as RFC 4180, lines ending in CRLF, newest record first. The first line holds the column
names:

| Column          | Content                                                              |
| --------------- | -------------------------------------------------------------------- |
| `id`            | The record's number                                                  |
| `occurred_at`   | The time in UTC, ISO 8601 (`2027-03-20T18:30:00Z`)                   |
| `action`        | The code of the action, such as `bookings.updated`                   |
| `actor_account` | The number of the account that acted; empty for the system           |
| `actor_label`   | The operator of a console command, or the system for background work |
| `subject_type`  | The kind of record acted on, such as `booking`                       |
| `subject_id`    | The number or key of that record                                     |
| `before`        | The values before the change, as JSON; empty when none               |
| `after`         | The values after the change, as JSON; empty when none                |
| `channel`       | `web`, `console` or `drain` (background work)                        |
| `address`       | The network address of a web request; empty otherwise                |

A value that starts with `=`, `+`, `-`, `@`, a tab or a carriage return is prefixed with `'`, so that a spreadsheet does not
read it as a formula.
