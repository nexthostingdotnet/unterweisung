<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Staff Briefings & Policies

Assign briefings, trainings and policies to groups and record who confirmed what and when

[![Licence: AGPL-3.0-or-later](https://img.shields.io/badge/licence-AGPL--3.0--or--later-blue)](LICENSE)
[![GitHub release](https://img.shields.io/github/v/release/nexthostingdotnet/unterweisung)](https://github.com/nexthostingdotnet/unterweisung/releases)
[![Nextcloud 34–35](https://img.shields.io/badge/Nextcloud-34%E2%80%9335-0082c9)](https://apps.nextcloud.com/apps/unterweisung)

- App Store: https://apps.nextcloud.com/apps/unterweisung
- Website: https://nexthosting.net/en/apps/staff-briefings
- Licence: AGPL-3.0-or-later
- Nextcloud: 34–35
- The free version sends nothing to us ([what the licence check sends](#what-the-licence-check-sends)).

App for Nextcloud by Nexthosting (nexthosting.net).

## What the app does

- **Free:** your own briefings and policies (text sections, a document from Nextcloud Files, an optional quiz), assigned
  to groups; each person confirms with date and time, always for a specific version. Repeat intervals (for example every
  12 months), deadlines with reminders, overview per briefing and CSV export. Every confirmation is appended to a hash
  chain; the evidence export (ZIP) contains the chain, all versions with their documents, the table and a stand-alone
  script (`pruefen.php`) that recomputes everything without this app. On its own the chain only shows that the export
  is consistent; with Plus time anchors the script also shows up to which entry the chain existed at a signed point in
  time (see `LIESMICH.txt` in the export). A skeleton for occupational safety briefings is included; its content comes from your
  own risk assessment. The app documents the briefing; it does not replace it.
- **Plus:** maintained content packages (information security, phishing, data protection, NIS2 duties of management)
  in eight languages with version, date and references; participation **without an account** by link or QR code;
  time anchors for the confirmation chain.

### Further transfers with Plus (each only with a key or trial)

- **Content packages:** at most once a day, and when an administrator clicks "Update now", the licence job asks
  lizenz.nexthosting.net for the current version of each package and sends the same fields as the licence check plus
  the package name and the version it already has. The answer is signed; the app checks it before storing it.
- **Time anchors** (can be switched off in the app settings): at most once a day the app sends the fields of the licence
  check plus the date, the sequence number and the SHA-256 hash of the newest link in the confirmation chain. It never
  sends names, contents or confirmations. The signed receipt is stored with the chain and included in the export.

### Participation without an account

A link (or its QR code) opens a public page with the content and a form: full name, optionally one more field you
define (for example the department), the quiz if there is one and the confirmation. The page loads no scripts and the app stores no IP
address with the confirmation (only Nextcloud's own technically necessary session cookie is set).

- **Limits per link:** every link has a maximum number of confirmations (default 100, up to 100,000) and an optional
  end date. Submissions are additionally limited per link (default 30 per 10 minutes and 200 per day, adjustable for
  events); when a limit is hit, the person who created the link gets a notification (if that person can no longer
  manage briefings, the Nextcloud administrators get it). Nextcloud's own rate limit applies per IP address on top of
  that. The limits are checked before an entry is written, so submissions arriving at exactly the same moment can
  exceed a limit by a few entries.
- **Anyone with the link can confirm with any name.** A link is meant for a known circle (visitors at the reception,
  contractors on site). If it is passed on, switch it off; entries that are not genuine can be **cancelled** in the
  overview. A cancellation does not delete anything: it adds an entry with the name of the manager and the reason to
  the chain, and the cancelled entry no longer counts. Its place on the link becomes free again, so switch off a link
  that was passed on before cancelling.
- A link that has been used cannot be deleted, only switched off, so the documentation stays complete.
- Good to know: the link token is part of the address, so it appears in the access log of the web server like any other
  address. If an error is logged while the public page is open, Nextcloud adds the address and the IP address of the
  request to the line in `nextcloud.log`, as it does for every log line. The quiz can be repeated and shows which answers were wrong (it is a learning check, not an exam). The
  document of a content can be downloaded through the link without a submission limit.

### Who can see what

Nextcloud administrators and members of the manager groups (app settings) manage contents, see the status of every
assigned person and export the documentation. To assign contents, managers can pick from all groups of this Nextcloud
and see their members' display names and whether they confirmed, independent of Nextcloud's sharing settings. Choose
the manager groups accordingly. Participants only see contents assigned to them, the current version and versions they
confirmed themselves.

## Free and Plus

The free features work without any connection to Nexthosting. Plus is a paid subscription and is unlocked
with a key (Administration settings → Staff Briefings & Policies → Plus). A 30-day trial can be started there as well.

### What the licence check sends

Without a key and without a trial this app sends nothing to us. With a key or trial it checks once a day with
lizenz.nexthosting.net (server in Germany) and sends only the key, a non-reversible identifier of this Nextcloud,
the address of this Nextcloud (host and path, in plain text, shown in your customer account), the app and Nextcloud
versions and a random number. The web server log keeps the IP address shortened for at most 7 days; the licence
database stores only a checksum of the shortened network (at most 30 days, for trials 12 months). When the trial starts it additionally sends a hash of the
address only. The licence check never sends: content, files, user names, email addresses, user counts. If our server cannot be reached,
Plus keeps working for 14 days. If Plus ends, all data stays readable and exportable.

### Diagnostic report and anonymous usage statistics

Both are in the administration settings of the app (Nextcloud administrators only).

- **Diagnostic report:** a text report for support with versions, settings, background jobs and recent errors of this
  app. Names, email and web addresses, paths, contents, passwords and keys are removed. It is only shown in the
  browser to copy or download; nothing is sent automatically.
- **Anonymous usage statistics:** off by default; nothing is sent unless an administrator switches it on. "Show
  example" shows the exact data. When on, at most once a week: a random identifier created only for this (not
  derived from this Nextcloud, its address or a key; renewable), app and version, main versions of Nextcloud and PHP,
  database type, default language, Plus yes/no, the number of users and of objects of the app only as a rough range
  (for example 11-50) and which functions are set up (yes/no). Our server does not store the IP address and deletes
  the data after 13 months. Switching off stops the sending at once and deletes the identifier.

## Disabling and removing

Confirmations are evidence. Disabling or removing the app keeps all contents, confirmations and copied documents, so
everything is back when the app is enabled again (also after a Nextcloud upgrade). To delete everything, first save the
evidence export to a new file on the server, then delete:

```
occ unterweisung:entfernen --bestaetigen --nachweis=/path/to/briefings-evidence.zip
occ app:remove unterweisung
```

Without saving the export: `occ unterweisung:entfernen --bestaetigen --ohne-nachweis`. A new chain then starts at entry 1.
Disabling also removes the licence key from this Nextcloud (it stays in your customer account).
With Plus, a time anchor is refused while the newest entry of the new chain has a number that the old chain had
already anchored with the same licence; it works again once a new confirmation arrives. The same applies after
restoring an older database backup. If the evidence export cannot be complete (a version or document is missing in
the storage, or the chain is broken), `entfernen` stops and deletes nothing.

## Development

```
npm ci && npm run build        # frontend
composer install               # PHP tools (psalm, php-cs-fixer, phpunit in vendor-bin/)
composer test:unit && composer psalm && composer cs:check
npm run lint && npm run typecheck && npm test
```

Support: support@nexthosting.net
