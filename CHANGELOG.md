# Changelog

## Unreleased (branch typo3-v13)

TYPO3 v13.4 LTS support on its own branch, with the features of 2.4.0
(listed below) and the status webhook. The main branch stays on TYPO3 v14. No releases: install
`vkemeter/opinion:dev-typo3-v13`.

- Requires TYPO3 v13.4 and the system extension `setup` (link to the user
  settings).
- Update from an earlier state of this branch: run
  `vendor/bin/typo3 extension:setup` for the new columns `video`,
  `context_at_end`, `backend_url`, `pins` and `delivery_channels`.
- No upgrade wizard: installations on TYPO3 v13 start with this branch. The
  notes on the wizard in the sections below do not apply.
- Own translations of categories and statuses are registered with
  `SYS/locallangXMLOverride` for
  `EXT:opinion/Resources/Private/Language/locallang.xlf` instead of
  `LANG/resourceOverrides`.
- Run `vendor/bin/typo3 extension:setup` after installing `reactions` (TYPO3
  13.4) for the new column `tx_opinion_status_map`; the module is
  :guilabel:`System > Reactions` on TYPO3 13.
- Status webhook for ticket systems: with the TYPO3 extension `reactions`
  (`typo3/cms-reactions`, suggested, not required) installed, administrators
  create a reaction of the type *Opinion: set feedback status*. A ticket
  system posts `{"uid": 123, "status": "Done"}` to its URL with the secret in
  the header `x-api-key`, and the feedback gets the status. Each reaction has
  its own status mapping (for example `Done=closed`); configured status values
  work without one. The change is logged, triggers no delivery and adds
  nothing to the conversation. Run the database compare after installing
  `reactions` (new column `tx_opinion_status_map` in `sys_reaction`).
- Every delivery names the feedback uid, so a ticket created from it can
  refer to the feedback: the email subject and the Slack summary start with
  `#<uid>` (`[Opinion] #123 [Bug/high] …`), and every email shows the uid
  with a link to the detail view, also without a video. Update mail filters
  that match the start of the old subject.

## 2.4.0 – 2026-12-15

- Slack delivery channel: with the new settings `slackEnabled` and
  `slackWebhookUrl` (tab *Slack*), every feedback is also posted to a Slack
  incoming webhook. The
  message has category, severity, the message, the sender's name, the
  reported URL and a link to the detail view; screenshots, videos and the
  sender's email address are never sent. Feedback text is escaped, so it
  cannot notify a channel or create links. The URL never appears in a log.
  Off by default, which keeps the email-only behaviour.
- Delivery status per channel: each feedback records whether every channel
  succeeded, and the detail view lists them. *Deliver again* and
  `opinion:redeliver` run only the channels that have not delivered yet, so a
  failed Slack post never sends the email a second time. A channel enabled
  later is not used for older feedback. Run the database compare (new column
  `delivery_channels`). Failed feedback stored before this version has no
  channel status; its next attempt runs every enabled channel once.
- `opinion:cleanup` also deletes screenshots and videos that belong to no
  feedback record (older than one hour), for example files left behind after
  the database was reset, and removes month and year folders of the storage
  that it left empty. Thumbnails of deleted captures go with them.
- The Filelist no longer shows broken thumbnails and previews for the storage
  "Opinion screenshots": screenshots and videos have no public URL there, and
  no thumbnails of them are written to the processing folder.
- The delivery log in the detail view keeps its line breaks again: each
  channel and each attempt is on its own line.

## 2.3.1 – 2026-11-28

- The browser test of the pin size no longer depends on the size of the tab
  capture, so it passes on Linux CI too. No change to the extension itself;
  this release replaces 2.3.0, whose tag was moved after publication.

## 2.3.0 – 2026-11-27

- Numbered pins with a comment each in the screenshot editor. They replace
  the text tool: a click sets a badge (1, 2, 3, …, at most 20) and opens a
  comment box (several lines, "Cancel" and "Add"); the comment is sent as text
  next to the screenshot. The dialog lists the comments below
  the preview; the detail view and the email show them as numbered list. Pins
  outside the crop frame are cut off with their comment. New read-only field
  `pins`; run `extension:setup` (or the database analyzer) after the update
- The capture buttons of the dialog are placed above the preview, so they are
  not missed on small screens; "Mark up" and "Remove" have the style of
  "Retake" and an icon
- `opinion:redeliver` delivers the oldest feedback first by its creation time,
  also for imported or backdated records (it ordered by uid before)
- The upgrade wizard "Opinion: page of existing feedback" is done after it ran,
  also when a stored context holds an invalid page such as `"twelve"`; such
  feedback keeps no page

## 2.2.0 – 2026-11-25

- Video of the browser tab as an alternative to the screenshot, off by default
  (`videoEnabled` in the new tab "Video"). A switch in the dialog chooses
  between screenshot and video; the dialog warns that everything visible and typed is in the video, closes
  while recording and opens again with the input kept. A bar shows the
  remaining time, clicks are marked, the recording stops at `videoMaxDuration`
  (default 60 s, 10–300), before the upload limit, on "Stop" and when the
  sharing ends. In the backend it continues across saving records and
  switching modules and stores the context at the end. MP4 or WebM, at most
  `videoMaxDuration` × 160 KB, stored and protected like screenshots and
  deleted by `opinion:cleanup`. The email links the detail view instead of
  attaching the video; the module plays it (with seeking) and marks it in the
  list. Run `vendor/bin/typo3 extension:setup` for the new columns `video`,
  `context_at_end` and `backend_url`
- Delivery channels get the stored video, the feedback uid and the backend URL
  through `Submission` (`videoFile`, `feedbackUid`, `backendUrl`);
  `DeliveryChannelInterface` is unchanged
- `opinion:cleanup` reports deleted "file(s)" instead of "screenshot(s)", as it
  counts videos as well
- The feedback dialog has a new look after Bootstrap 6 (own stylesheet, no
  Bootstrap needed): header with a close button, a body that scrolls on low
  windows while Send stays visible, rounded controls with a focus ring, red
  invalid fields, solid buttons and a short opening animation (none with reduced
  motion). It is dark when the system prefers it and, in the backend, when the
  TYPO3 colour scheme is dark. The annotation editor uses the same look
- Accessibility of the dialog and the module: the page behind the dialog no
  longer scrolls along, focus rings, the selected tool and colour and the
  select arrow stay visible in Windows high contrast, Enter and Escape in the
  annotation text field no longer interrupt Japanese, Chinese or Korean input,
  the dialog titles are level-1 headings, the screenshot and video icons in the
  list are announced by screen readers and the pagination has a name
- Fix: taking a screenshot no longer waits forever on a page that does not
  change while the tab is shared

## 2.1.0 – 2026-11-24

- Processing statuses are configurable: `statuses` (default
  `new,in_progress,closed`, same syntax as `categories`, the first one is the
  status of new feedback), `closedStatuses` (default `closed`, every other
  status counts as open in the page module, the admin panel and the
  dashboard) and `reopenStatus` (default `in_progress`, the status after a
  reply of the sender to closed feedback). Badges follow the role: first
  status *info*, closed *success*, others *warning*. `opinion:cleanup --status`
  accepts the configured statuses. No database change: the column keeps its
  default `new`
- Categories are configurable: the new setting `categories` (default
  `bug,content,idea,other`) lists the categories of the dialog as `value` or
  `value=Label`, in their order. A translation `category.<value>` (also from a
  `LANG/resourceOverrides` file) wins over the label. Feedback keeps its
  category when it is removed from the list later; it is still shown and
  delivered again, only the filter of the module offers the configured
  categories
- The email subject shows the label of the category instead of its value,
  e.g. `[Opinion] [Bug/high] …` instead of `[Opinion] [bug/high] …` (in German
  `[Fehler/high]`). Adjust mail filters that match the old subject
- `opinion:cleanup --days=0` deletes feedback regardless of age, and the new
  option `--status` (e.g. `--status=closed` or `--status=new,closed`) deletes
  only feedback with these processing statuses, combined with the age
  (`--days`, default `retentionDays`)

## 2.0.1 – 2026-11-24

- Security: the reported URL is linked in the detail view and the email only
  when its host belongs to a configured site (site or language base), in the
  detail view also when it is the host of the backend; other URLs and URLs
  with a backslash are shown as text
- Security: `deniedUrlParameters` also removes parameters from the fragment
  (`#access_token=…`, `#/reset?token=…`); anchors and routes are kept.
  Feedback stored before is not changed
- Fix: the dashboard widgets "Open feedback" and "New messages" no longer
  show the button to the module "Feedback" to users who may not open it

## 2.0.0 – 2026-11-23

Upgrade from 1.x:

1. Update the database schema: `vendor/bin/typo3 extension:setup`
   (new tables `tx_opinion_message`, `tx_opinion_read`, new column
   `tx_opinion_feedback.page_uid`).
2. Optional: `composer require typo3/cms-dashboard` for the dashboard widgets;
   allow editors the widgets and add `admPanel.enable.opinion = 1` where the
   admin panel list should appear.

- **Breaking:** screenshots are delivered through the backend route
  `opinion_screenshot` (access inherited from the module "Feedback") instead
  of the file dump. File dump URLs (`eID=dumpFile`) of screenshots and their
  processed variants always answer `403`, also for administrators; links
  copied from the detail view before stop working. The Core does the whole
  session check now
- **Breaking:** the POST routes `opinion_feedback.status` and
  `opinion_feedback.message` are replaced by `opinion_feedback.save`
- Added: a conversation per feedback in the module "Feedback": administrators
  and the sender exchange plain-text messages as a thread, without email. A
  reply of the sender reopens closed feedback. The list shows the number of
  messages and marks unread ones as *New*; the module menu entry "Feedback"
  counts the feedback entries with unread messages. `opinion:cleanup` deletes
  messages with their feedback. Extension setting `conversation` (default on)
  switches it off
- Added: open feedback of a page is shown where people work on it: the admin
  panel lists the open frontend feedback of the current page under "Feedback
  on this page" (links to the module for administrators), the page module
  shows the open frontend and backend feedback of the page in a collapsible
  box
- Added: dashboard widgets "Open feedback", "New messages" and "Latest
  feedback" in the widget group "Feedback", with the access rules of the
  module. The Core extension dashboard is optional (`suggest`)
- Added: the screenshot editor crops the screenshot to the relevant part (only
  that part is sent) and places short text notes in the selected colour
- Changed: the detail view saves message and status with one form and one
  button "Save", so neither change is lost; message and screenshot are side by
  side, the conversation follows as a centred thread, the collected details
  are collapsed by default
- Changed: the toolbar of the screenshot editor shows small icon buttons with
  tooltips (icons from the TYPO3 icons), all tools and actions in one row
- Changed: the extension settings show labelled tabs "Email" and "Storage";
  `disabledDeliveryChannels` moved to the tab "Basic"
- Changed: the record edit form no longer shows the screenshot field
- Fixed: feedback of editors with screenshot failed in the email delivery
  ("You are not allowed to access that file"); the screenshot is now read on
  behalf of the system, as it is stored
- Fixed: senders and authors without real name are shown with their username
  in the module instead of an empty name
- Removed: `AdminRequestChecker` and `AdminRequestCheckerInterface`

## 1.2.1 – 2026-11-23

- Fixed: errors while writing the screenshot into the storage (folder
  creation, permissions, full disk) are answered with `503` and the hint to
  send without screenshot instead of a bare `500`

## 1.2.0 – 2026-11-20

- **Breaking:** the module "Feedback" moved from Admin Tools to its own entry in
  the module menu. Editors with `options.opinion.enable = 1` and the module
  granted in their backend group see their own feedback there (message,
  screenshot, details, status); delivery details and actions stay with
  administrators. Screenshots are served to administrators and the sender
- Added: processing status `new`, `in_progress` or `closed` per feedback,
  shown in the list and set by administrators in the detail view. Needs a
  database schema update (`extension:setup`); existing feedback becomes `new`
- Added: search (message, sender, reported URL, page title) and filters for
  status, category, severity, source and delivery status in the module list;
  they stay in the URL when paging and returning from the detail view
- Added: the detail view and the email show the reported URL once as link,
  instead of twice as text in the tables of collected details
- Added: the list shows the sender's email address (as at submission time) as
  mailto link
- Changed (internal): `AdminRequestCheckerInterface::isAdminRequest()` is
  replaced by `getAuthenticatedBackendUser()`

## 1.1.0 – 2026-11-20

- Added: extension configuration `disabledDeliveryChannels` switches delivery
  channels off by identifier, e.g. `email`, also custom channels
- Added: delivery status `skipped` ("Not delivered") when no channel is
  enabled; such feedback is not delivered again. Without any channel feedback
  previously stayed `pending` and was retried by `opinion:redeliver`

## 1.0.1 – 2026-11-20

- Fixed: `opinion:redeliver` and "Deliver again" count a feedback record that
  cannot be rebuilt (unknown category, severity or source) as a failed
  attempt and note the reason in its log, so `redeliverMaxAttempts` ends its
  retries instead of failing every run
- Documentation: the endpoint answers `429` above the rate limit and `403`
  without a valid email address of the sender

## 1.0.0 – 2026-10-21

First public release for TYPO3 v14.3 and PHP 8.4/8.5.

- Feedback dialog with description, category, severity and an optional
  screenshot of the current browser tab (`getDisplayMedia()`, HTTPS only)
- Screenshot annotation: rectangle, arrow, black out, undo; the markings are
  burnt into the image
- Entry points: "Feedback" in the frontend admin panel and a button in the
  backend toolbar
- Feedback stored as read-only records on the root level, screenshots in a
  non-public file storage below `var/opinion/`
- Delivery by email; failed deliveries are retried by `opinion:redeliver` or
  the button "Deliver again" in the admin module
- Admin module "Admin Tools → Feedback" with list and detail view
- One switch per collected detail and a denylist for URL parameters
- Email address of the sender required, rate limit per backend user
- `opinion:cleanup` deletes feedback after the retention period
- Site set `vkemeter/opinion` to show the admin panel
