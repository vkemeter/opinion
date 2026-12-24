..  _introduction:

============
Introduction
============

..  _what-it-does:

What does it do?
================

Opinion adds a feedback dialog to the TYPO3 frontend and backend. Editors who
notice a problem — a cropped image, a typo, a broken layout, an idea — describe
it right where they see it. The extension attaches what the team needs to
reproduce it, stores the feedback and sends it by email and, when switched on,
to Slack.

..  figure:: /Images/FeedbackDialog.png
    :alt: The feedback dialog with message, category, severity and a screenshot
    :class: with-border with-shadow

    The feedback dialog with a screenshot of the current page

..  _features:

Features
========

*   **Two entry points:** the entry "Feedback" in the frontend admin panel and
    a button in the backend toolbar. Both open the same dialog.
*   **Message, category and severity:** configurable categories (by default
    *Bug*, *Content*, *Idea*, *Other*); severities *Low*, *Normal*, *High*.
*   **Screenshot of the current tab** via the browser's screen capture
    (`getDisplayMedia()`), with preview, retake and remove.
*   **Mark up the screenshot** in a full-screen editor: rectangle, arrow,
    numbered pins with a comment each, black out and crop. Markings are burnt
    into the image in the browser; only the cropped part is sent. The pin
    comments are listed in the module and the email.
*   **Video of the current tab** instead of the screenshot, off by default:
    the dialog closes while recording, clicks are marked, and in the backend
    the recording continues across modules.
*   **Collected details** about browser, server and the current page or
    backend module, each of which an administrator can switch off.
*   **Stored first, delivered second:** every submission is saved as a record;
    a failing mail transport never loses feedback. Each delivery channel keeps
    its own delivery status, and a new attempt runs only the channels that
    failed.
*   **Email delivery** to configurable recipients, the sender as reply-to,
    the screenshot inline and attached, a video as a link to the detail view.
    The subject starts with the feedback uid, for example `#123`, and the
    email links the detail view.
*   **Slack delivery** (optional, off by default) to an incoming webhook:
    summary, message, sender and a link to the detail view, never screenshots
    or videos. Mentions in the feedback text notify nobody.
*   **Module "Feedback"** with search, filters, a list and a detail view, and a
    configurable processing status (by default *New*, *In progress*,
    *Closed*). Administrators see all
    feedback, editors their own.
*   **Conversation** per feedback between administrators and the sender, in
    the module and without email; unread messages are counted on the module
    menu entry.
*   **Status from a ticket system** (with the optional TYPO3 extension
    `reactions`): a ticket system such as Jira or GitLab sets the status of a
    feedback through a reaction, with its own mapping of status names. See
    :ref:`administration-webhook`.
*   **Feedback per page:** the open feedback of a page in the admin panel and
    in the page module, so a problem is not reported twice.
*   **Dashboard widgets** for open feedback, new messages and the latest
    feedback (with the optional TYPO3 dashboard).
*   **Non-public storage** of screenshots and videos outside the web root, delivered only
    through the module to administrators and the sender.
*   **Retention:** the console command `opinion:cleanup` deletes old feedback,
    also as a Scheduler task.

..  _requirements:

Requirements
============

*   TYPO3 v13.4 with the system extension `setup` (branch `typo3-v13`; TYPO3 v14
    is supported by the main branch)
*   PHP 8.4 or 8.5
*   HTTPS for screenshots and videos: browsers allow screen capture in secure
    contexts only
*   For videos: PHP upload limits that fit the maximum duration, see
    :ref:`configuration-video-upload-limits`
*   A configured mail transport for the email delivery

..  note::
    For TYPO3 v13.4, use the branch
    `typo3-v13 <https://github.com/vkemeter/opinion/tree/typo3-v13>`__: same
    features, no releases (`composer require vkemeter/opinion:dev-typo3-v13`).

..  _languages:

Languages
=========

The user interface is available in English and German. Labels follow the
language of the backend user.
