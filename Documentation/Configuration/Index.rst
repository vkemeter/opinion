..  _configuration:

=============
Configuration
=============

..  _configuration-extension:

Extension configuration
=======================

:guilabel:`Admin Tools > Settings > Extension Configuration > opinion`

..  confval-menu::
    :name: confval-menu-extension-configuration
    :display: table
    :type:
    :default:

..  confval:: disabledDeliveryChannels
    :name: extconf-disableddeliverychannels
    :type: string
    :default: (empty)

    Comma-separated identifiers of delivery channels that do not deliver
    feedback. The email channel has the identifier `email`, the Slack channel
    `slack`; a
    :ref:`custom channel <developer-delivery-channel>` is switched off by the
    identifier it returns from :php:`getIdentifier()`. Unknown identifiers are
    ignored and logged as warning. Empty means every channel delivers.

    With every channel switched off, feedback is only stored and gets the
    delivery status "not delivered"; it is not delivered again later, also not
    after a channel is switched on again.

..  confval:: categories
    :name: extconf-categories
    :type: string
    :default: `bug,content,idea,other`

    Categories offered in the feedback dialog, in this order; the first one is
    preselected. Comma-separated entries `value` or `value=Label`, for example
    `bug,content,question=Question,design`.

    *   A value consists of 1 to 30 characters `a-z`, `0-9`, `_` and `-` and
        starts with a letter or digit. Invalid entries and repeated values are
        ignored, the first occurrence wins. Without a valid entry the default
        list applies.
    *   The label shown in the dialog, the module, the dashboard and the email
        is the translation `category.<value>` of `locallang.xlf` if it exists,
        otherwise the configured label, otherwise the value. The four default
        values are translated into English and German; a configured label for
        them is only a fallback.
    *   Feedback keeps its category when the value is removed later. It is
        still listed and delivered again, but the filter of the module only
        offers the configured categories.
    *   The email subject contains the label too, in the language of the email
        body, for example `[Opinion] [Question/normal] …`.

    To translate an own category, add the translation to a language file and
    register it as override of `EXT:opinion/Resources/Private/Language/locallang.xlf`, for example in
    :file:`ext_localconf.php` of a site package:

    ..  code-block:: php
        :caption: EXT:my_sitepackage/ext_localconf.php

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['EXT:opinion/Resources/Private/Language/locallang.xlf'][]
            = 'EXT:my_sitepackage/Resources/Private/Language/Overrides/opinion.xlf';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['de']['EXT:opinion/Resources/Private/Language/locallang.xlf'][]
            = 'EXT:my_sitepackage/Resources/Private/Language/Overrides/de.opinion.xlf';

    ..  code-block:: xml
        :caption: EXT:my_sitepackage/Resources/Private/Language/Overrides/de.opinion.xlf

        <trans-unit id="category.question">
            <source>Question</source>
            <target>Frage</target>
        </trans-unit>

..  confval:: statuses
    :name: extconf-statuses
    :type: string
    :default: `new,in_progress,closed`

    Processing statuses of feedback, in this order, with the same syntax and
    rules as :confval:`extconf-categories`, for example
    `new,in_progress,waiting=Waiting for reply,closed,rejected=Rejected`.

    *   The **first** status is the status of new feedback. Putting another
        value first changes the status of every feedback sent from then on.
    *   Labels follow the translation `status.<value>` of `locallang.xlf`, then
        the configured label, then the value. Own statuses are translated with
        a `SYS/locallangXMLOverride` file as shown for the categories.
    *   Administrators can set every configured status. Feedback keeps a status
        that is removed later; it is still shown, counts as open and can no
        longer be chosen or filtered.

..  confval:: closedStatuses
    :name: extconf-closedstatuses
    :type: string
    :default: `closed`

    Comma-separated statuses that count as done. Every other status is open:
    open feedback is listed in the page module and the admin panel and counted
    by the dashboard widget "Open feedback". The first status of
    :confval:`extconf-statuses` and values that are not configured are
    ignored. Empty means no status is closed, so every feedback stays open.

..  confval:: reopenStatus
    :name: extconf-reopenstatus
    :type: string
    :default: `in_progress`

    Status a closed feedback gets when its sender writes a message in the
    conversation. If the value is not a configured, open status, the first
    status of :confval:`extconf-statuses` is used.

..  confval:: recipients
    :name: extconf-recipients
    :type: string
    :default: (empty)

    Comma-separated email addresses that receive the feedback. Invalid
    addresses are ignored. Without a valid recipient the feedback is still
    stored, its delivery status is "failed".

..  confval:: subjectPrefix
    :name: extconf-subjectprefix
    :type: string
    :default: `[Opinion]`

    Prefix of the email subject. The subject continues with category,
    severity and the beginning of the message, for example
    `[Opinion] [Bug/high] The teaser image is cropped`; the category is shown with
    its label.

..  confval:: redeliverMaxAttempts
    :name: extconf-redelivermaxattempts
    :type: int
    :default: 5

    Delivery attempts, counting the first one, after which
    :ref:`opinion:redeliver <administration-redeliver>` gives up on a
    feedback. `0` retries without limit. :guilabel:`Deliver again` in the
    admin module is always possible.

..  confval:: rateLimit
    :name: extconf-ratelimit
    :type: int
    :default: 10

    Feedback a backend user may send per hour, administrators included. Only
    valid submissions count. Above the limit the dialog shows a notice and the
    endpoint answers `429` with a `Retry-After` header. `0` switches the limit
    off.

..  confval:: retentionDays
    :name: extconf-retentiondays
    :type: int
    :default: 180

    Age in days after which :ref:`opinion:cleanup <administration-cleanup>`
    deletes feedback records and their screenshots and videos.

..  confval:: enabled
    :name: extconf-enabled
    :type: boolean
    :default: 1

    `0` hides the feedback triggers for everybody and rejects submissions.

..  confval:: conversation
    :name: extconf-conversation
    :type: boolean
    :default: 1

    `1`: administrators and the sender of a feedback exchange messages in the
    module :guilabel:`Feedback` (see :ref:`administration-module`). `0` hides
    the conversation, the message field, the conversation column of the list
    and the badge on the module menu, and rejects new messages. Stored
    messages are kept and deleted by `opinion:cleanup` as before.

..  _configuration-slack:

Slack
=====

The tab :guilabel:`Slack` of the extension configuration posts every feedback
into a Slack channel as well, next to the email. It is off by default.

..  confval:: slackEnabled
    :name: extconf-slackenabled
    :type: boolean
    :default: 0

    `1`: every feedback is also posted to :confval:`extconf-slackwebhookurl`.
    `0`: no Slack messages, as if `slack` were listed in
    :confval:`extconf-disableddeliverychannels`, also when a URL is set.
    Switched on without a valid `https` URL, the Slack channel fails and the
    feedback gets the delivery status *Failed*.

..  confval:: slackWebhookUrl
    :name: extconf-slackwebhookurl
    :type: string
    :default: (empty)

    URL of a Slack incoming webhook, for example
    `https://hooks.slack.com/services/T000/B000/XXXX`. Create it in Slack
    under :guilabel:`Apps > Incoming Webhooks` for the channel that should
    receive the feedback. Only `https` URLs are accepted.

    The URL is a secret: anyone who knows it can post into the channel. It
    never appears in the delivery log, the system log or the admin module.
    Keep it out of version control, for example by setting it from an
    environment variable in :file:`config/system/additional.php`:

    ..  code-block:: php

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['opinion']['slackWebhookUrl'] = getenv('OPINION_SLACK_WEBHOOK_URL') ?: '';

The message contains category, severity and the start of the message as
title, the message (shortened to 2000 characters), the sender's name, the
number of pins, the reported URL and a link to the detail view in the backend.
It says whether a screenshot or video exists, but never sends them: captures
stay in the installation and are opened through the link. Text from the
feedback is escaped, so it cannot notify a channel (`<!channel>`) or create
links.

..  note::
    With Slack switched on, the message text, the sender's name and the reported URL
    leave the installation for Slack. The email address of the sender, the
    collected details, screenshots and videos are not sent.

Only feedback submitted after Slack was switched on is posted; older feedback is
not posted when it is delivered again (see
:ref:`delivery status per channel <administration-redeliver>`).

..  _configuration-video:

Video
=====

The tab :guilabel:`Video` of the extension configuration switches the video
of the browser tab on. It is off by default: everything visible in the tab and
everything typed during the recording is in the video and cannot be blacked
out.

..  confval:: videoEnabled
    :name: extconf-videoenabled
    :type: boolean
    :default: 0

    `1`: the dialog offers :guilabel:`Screenshot` · :guilabel:`Video` in the
    admin panel and the backend toolbar (see :ref:`usage-video`), and the
    endpoint accepts videos. `0`: screenshots only; a video is rejected with
    `422`.

..  confval:: videoMaxDuration
    :name: extconf-videomaxduration
    :type: int
    :default: 60

    Maximum length of a video in seconds; values outside 10–300 are set to
    the nearest limit. The server accepts videos of at most this length ×
    160 KB, by default 9.4 MB.

..  _configuration-video-upload-limits:

PHP upload limits
-----------------

A video is sent in one request, so `upload_max_filesize` and `post_max_size`
of PHP must allow it, for example for the default of 60 seconds:

..  code-block:: ini
    :caption: php.ini

    upload_max_filesize = 10M
    post_max_size = 12M

The dialog takes the smallest of the server limit, `upload_max_filesize` and
`post_max_size` (minus 256 KB for the other fields) and stops the recording
in time: with `upload_max_filesize = 2M` a recording stops after 12 seconds.
When the limits allow less than 10 seconds, the dialog does not offer video.
The web server may have an own limit for the request size, for example
`client_max_body_size` of nginx.

..  _configuration-email:

Email sender
------------

The email is sent from
`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress']`. The backend
user who sent the feedback becomes reply-to, so the team can answer directly.

..  _configuration-collected-details:

Collected details
=================

The tab :guilabel:`Collected details` of the extension configuration has a
switch for every detail that is attached to the feedback. All are on by
default. A switched-off detail is not collected by the browser and is removed
on the server, even if a request sends it.

The sender (name, username, email address) is always kept, the team needs it
to answer.

..  _configuration-collected-details-browser:

Browser
-------

Collected by the browser. Cookies, `localStorage` and `sessionStorage` are
never read.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    *   -   Setting
        -   Detail
    *   -   `collect_client_url`
        -   Page URL
    *   -   `collect_client_title`
        -   Page title
    *   -   `collect_client_userAgent`
        -   User agent
    *   -   `collect_client_userAgentData`
        -   Browser brands, platform, mobile (User-Agent Client Hints)
    *   -   `collect_client_language`
        -   Browser language
    *   -   `collect_client_languages`
        -   Preferred languages
    *   -   `collect_client_timezone`
        -   Time zone
    *   -   `collect_client_screen`
        -   Screen size and color depth
    *   -   `collect_client_viewport`
        -   Viewport size
    *   -   `collect_client_devicePixelRatio`
        -   Device pixel ratio
    *   -   `collect_client_colorScheme`
        -   Color scheme (light/dark)
    *   -   `collect_client_reducedMotion`
        -   Reduced motion preference
    *   -   `collect_client_online`
        -   Online state
    *   -   `collect_client_timestamp`
        -   Time in the browser

..  _configuration-collected-details-server:

Server
------

Determined on the server, never taken from the request body.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    *   -   Setting
        -   Detail
    *   -   `collect_system_typo3Version`
        -   TYPO3 version
    *   -   `collect_system_applicationContext`
        -   Application context
    *   -   `collect_system_phpVersion`
        -   PHP version
    *   -   `collect_system_ipAddress`
        -   IP address (anonymised)
    *   -   `collect_system_requestUserAgent`
        -   User agent sent to the server

..  _configuration-collected-details-context:

Page and module
---------------

Sent by the entry point and validated on the server. Entries marked
"admin panel" come from the admin panel tab :guilabel:`Info > General`; images
and document size are only known when the page was rendered without cache,
like in the admin panel itself.

..  list-table::
    :header-rows: 1
    :widths: 40 60

    *   -   Setting
        -   Detail
    *   -   `collect_context_page`
        -   Page uid and title
    *   -   `collect_context_site`
        -   Site (frontend)
    *   -   `collect_context_language`
        -   Language (frontend)
    *   -   `collect_context_workspace`
        -   Workspace (frontend)
    *   -   `collect_context_module`
        -   Module (backend)
    *   -   `collect_context_url`
        -   Module URL (backend)
    *   -   `collect_context_pageType`
        -   Page type (admin panel)
    *   -   `collect_context_cacheState`
        -   Cache state and reasons (admin panel)
    *   -   `collect_context_uncachedElements`
        -   Number of uncached elements (admin panel)
    *   -   `collect_context_parseTime`
        -   Parse time (admin panel)
    *   -   `collect_context_documentSize`
        -   Document size (admin panel)
    *   -   `collect_context_frontendUser`
        -   Simulated frontend user and groups (admin panel)
    *   -   `collect_context_imagesOnPage`
        -   Images on the page (admin panel)

..  _configuration-collected-details-url:

URLs
----

..  confval:: deniedUrlParameters
    :name: extconf-deniedurlparameters
    :type: string
    :default: `ADMCMD_*,logintype,user,pass,redirect_url,tx_felogin_login`

    Query parameters that are removed from the page URL (browser) and the
    module URL (backend) before the feedback is stored and sent, so preview,
    login or session parameters do not end up in the email. Comma-separated
    and case-insensitive; a trailing `*` matches a prefix, `ADMCMD_*` covers
    all preview parameters. For an array parameter like
    `tx_felogin_login[hash]` the base name `tx_felogin_login` is matched.

    The same parameters are removed from the fragment, so tokens like
    `#access_token=…` or `#/reset?token=…` are not stored either: from the part
    after the first `?` of the fragment, or from the whole fragment without
    `?`, read as parameters separated by `&`. All other parameters, anchors
    like `#comments` and routes like `#/reset` are kept as sent.

    The request token of backend URLs (`token`) is always removed. An empty
    value removes nothing else.

..  _configuration-access:

Who may send feedback
=====================

Administrators always may. Other backend users need the option
`options.opinion.enable` in their user or group TSconfig. It shows the feedback
triggers to the user and accepts their submissions:

..  code-block:: typoscript
    :caption: User or group TSconfig

    options.opinion.enable = 1

To see their own feedback in the module :guilabel:`Feedback`, these users also
need the module granted in their backend group (:guilabel:`Access Rights >
Modules > Feedback`). Without the TSconfig option the module stays closed even
when it is granted; with :confval:`extconf-enabled` switched off only
administrators can open it.

The dashboard widgets (see :ref:`usage-dashboard`) need to be allowed for
these users in their backend group (:guilabel:`Access Rights > Dashboard
widgets`), like every dashboard widget; they show data only to users who may
open the module.

Sending feedback also needs a valid email address in the user account, so the
team can answer. Users without one still see the trigger, but get a note with
a link to their user settings instead of the form; the endpoint rejects their
submissions as well.
