# Changelog

## 0.2.2 – 2026-12-21

- Editor: switching tabs or pages with unsaved changes no longer loses them. The app asks whether to save the draft, discard the changes or stay. The same applies to selected groups that have not been saved.
- Content packages: the note of a package ("adapt before publishing …") is for managers. It now appears in the editor and no longer on the page participants read.
- Links without account: a required extra question can no longer be skipped by leaving it empty.
- Links without account: after a failed quiz or a missing entry the page jumps to the message instead of the top of the text. Lists and dates are shown as in the app.
- Links without account: raising only "At most per 10 minutes" for an event no longer fails because of the daily limit.
- Assignment: a deleted group no longer blocks saving. Groups appear with their display names.
- Published content without a group shows a note with a link to the assignment. Before publishing, the app points out remaining passages in square brackets from a template.
- Content packages: the page says what to do while packages have not been fetched yet, and lists the packages without Plus as well.
- Documentation: "Anchor now" on a day that already has an anchor says that new entries are anchored tomorrow, instead of reporting the service as unreachable.
- Names with "&" or "<" are shown correctly in links, documents and references.
- Lines starting with "–" are shown as a list.
- A draft that was never published can no longer be archived by a direct request; it could not be restored.

## 0.2.1 – 2026-12-20

- Quiz editor on narrow screens: each answer gets the full row, with "Correct" below on the left and "Remove" on the right. The answer number stays visible and is part of the accessible names.
- Contents list on narrow screens: long template titles wrap instead of pushing the page sideways, and each course shows its status and counts directly below the title instead of a wide table.
- Content packages: before the first fetch the packages show readable names (for example "IT security") instead of internal keys.
- "My briefings": when nothing is assigned, managers see a quiet "Manage content" link to the editor.

## 0.2.0 – 2026-12-19

- Start page (administrators only): after a few days of real use the app may show one quiet card offering the free 30-day trial of Plus, and later one asking for an honest rating in the Nextcloud App Store. At most one card per page view, each with "Later" and "Don't show again". No notification, no pop-up. They can be switched off on the Plus page ("Hints in this app (trial, rating)").
- Plus hints at locked functions: administrators get a link straight to the trial button of the Plus page; other users are asked to contact their administrator.
- Plus page: a line "In the trial: …" says what the trial includes, and a link "What has changed?" leads to the list of maintained content changes (CHANGELOG-INHALTE.md).
- README and App Store description: store link, website, licence and supported Nextcloud versions at the top.
- App Store: the website link now points to the app's own page.

## 0.1.2 – 2026-12-18

- Plus page: the result of an action (for example starting the trial) appears right below the status, no longer at the bottom of the page.
- Plus page: a free trial can be paused at most 5 times. The dialog for removing the key says so, and after the 5th time the page explains why the trial cannot be continued again.

## 0.1.1 – 2026-12-18

- Plus page: if you remove the key of a running free trial, you can continue the trial on the same Nextcloud until its original end date (button "Continue free trial"). The confirmation dialog says so.
- Plus page: when the free trial has already been used, the page says so and shows "Buy Plus" instead of the trial button.
- Plus page: the links "Buy Plus" and "Prices and plans" open the right shop page. The message after too many attempts no longer says "wait a minute".

## 0.1.0 – 2026-12-15

First version.

- Own briefings and policies: learning pages with sections, a document from Nextcloud Files, optional quiz with a pass
  mark; published versions are fixed and get a hash.
- Assignment to groups, read confirmation for exactly one version, repeat intervals, deadlines and reminders.
- Overview per content, CSV export and evidence export (ZIP) with the confirmation chain, all versions, documents and a
  stand-alone check script (`pruefen.php`).
- Plus: maintained content packages in 8 languages (information security, phishing, data protection, NIS2 duties of
  management), participation without an account by link or QR code (limits per link, cancellation of entries), time
  anchors for the confirmation chain.
- Languages: English, German (informal and formal), Polish, French, Italian, Spanish, Dutch, Danish.
