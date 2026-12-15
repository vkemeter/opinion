<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Delivery;

use GuzzleHttp\Exception\ConnectException;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Resource\File;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Formatting\ConfiguredLabels;
use Vkemeter\Opinion\Formatting\FeedbackSummary;
use Vkemeter\Opinion\Link\LinkableHosts;
use Vkemeter\Opinion\Link\ReportedUrl;

/**
 * Posts a feedback to a Slack incoming webhook. Never sends files: captures stay in the
 * installation, the message links the detail view instead. The webhook URL is a secret
 * and never appears in a result message.
 */
final readonly class SlackDeliveryChannel implements DeliveryChannelInterface
{
    private const int MESSAGE_LENGTH = 2000;
    /** Slack limits of a header and a section text, counted after escaping */
    private const int HEADER_LIMIT = 150;
    private const int SECTION_LIMIT = 3000;
    private const int TIMEOUT_SECONDS = 10;

    public function __construct(
        private RequestFactory $requestFactory,
        private LinkableHosts $linkableHosts,
        private ConfiguredLabels $configuredLabels,
        private LanguageServiceFactory $languageServiceFactory,
        private Locales $locales,
    ) {}

    public function getIdentifier(): string
    {
        return 'slack';
    }

    public function deliver(Submission $submission, ?File $screenshot, OpinionConfiguration $configuration): DeliveryResult
    {
        $url = $configuration->slackWebhookUrl;
        if (strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https' || (string)parse_url($url, PHP_URL_HOST) === '') {
            return DeliveryResult::failure($this->getIdentifier(), 'invalid webhook URL, an https URL is required');
        }

        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $request = $request instanceof ServerRequestInterface ? $request : null;
        $languageService = $this->languageServiceFactory->create($request !== null ? $this->locales->createLocaleFromRequest($request) : 'default');
        $payload = $this->buildPayload(
            $submission,
            $screenshot instanceof File,
            $this->configuredLabels->label('category', $submission->category, $configuration, $languageService),
            $languageService,
        );

        try {
            $response = $this->requestFactory->request($url, 'POST', [
                'json' => $payload,
                'timeout' => self::TIMEOUT_SECONDS,
                'http_errors' => false,
                // A webhook never redirects; following one could send the feedback elsewhere or over plain HTTP
                'allow_redirects' => false,
            ]);
        } catch (\Throwable $exception) {
            // Messages of Guzzle and PSR-7 exceptions contain the request URI, which is the secret webhook URL
            return DeliveryResult::failure($this->getIdentifier(), $exception instanceof ConnectException
                ? 'connection failed or timed out'
                : 'request failed (' . new \ReflectionClass($exception)->getShortName() . ')');
        }

        $status = $response->getStatusCode();

        return $status >= 200 && $status < 300
            ? DeliveryResult::success($this->getIdentifier(), 'posted to Slack')
            : DeliveryResult::failure($this->getIdentifier(), 'HTTP ' . $status);
    }

    /**
     * @return array{text: string, blocks: list<array<string, mixed>>}
     */
    private function buildPayload(Submission $submission, bool $hasScreenshot, string $categoryLabel, LanguageService $languageService): array
    {
        $summary = FeedbackSummary::of($submission, $categoryLabel);
        $sender = $submission->systemInfo['backendUser'] ?? [];
        $sender = is_array($sender) ? $sender : [];
        $senderName = (string)($sender['realName'] ?? '') !== '' ? (string)$sender['realName'] : (string)($sender['username'] ?? '');

        $hints = [];
        if ($senderName !== '') {
            $hints[] = $this->translate($languageService, 'slack.sender', ['name' => $senderName]);
        }
        if ($hasScreenshot) {
            $hints[] = $this->translate($languageService, 'slack.screenshot');
        }
        if ($submission->videoFile instanceof File) {
            $hints[] = $this->translate($languageService, 'slack.video');
        }
        if ($submission->pins !== []) {
            $hints[] = $this->translate($languageService, 'slack.pins', ['count' => count($submission->pins)]);
        }

        $blocks = [
            ['type' => 'header', 'text' => self::plainText(self::shorten($summary, self::HEADER_LIMIT - 1, self::HEADER_LIMIT))],
            ['type' => 'section', 'text' => self::plainText(self::shorten($submission->message, self::MESSAGE_LENGTH, self::SECTION_LIMIT))],
        ];
        if ($hints !== []) {
            $blocks[] = ['type' => 'context', 'elements' => array_map(self::plainText(...), $hints)];
        }
        // Site hosts only: the host of the submit request is set by the sender (Host header)
        $reportedUrl = ReportedUrl::fromDetails($submission->clientInfo, $submission->context, $this->linkableHosts->forRequest(null), false);
        if ($reportedUrl !== null) {
            $blocks[] = ['type' => 'section', 'text' => self::mrkdwn($reportedUrl['linked']
                ? self::link($reportedUrl['url'], $reportedUrl['url'])
                // Slack does not link inside code
                : '`' . str_replace('`', '%60', self::escape($reportedUrl['url'])) . '`')];
        }
        if ($submission->backendUrl !== '' && $submission->feedbackUid > 0) {
            $blocks[] = ['type' => 'section', 'text' => self::mrkdwn(self::link(
                $submission->backendUrl . '/module/opinion/feedback/show?uid=' . $submission->feedbackUid,
                $this->translate($languageService, 'slack.open'),
            ))];
        }

        return ['text' => self::escape($summary), 'blocks' => $blocks];
    }

    /**
     * Slack reads &, < and > as control characters; escaped, the text cannot create mentions, channel notifications or links.
     */
    public static function escape(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    /**
     * The first $length characters followed by …, shortened further while the escaped text exceeds $limit.
     */
    public static function shorten(string $text, int $length, int $limit): string
    {
        $shortened = mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length)) . '…' : $text;
        while (mb_strlen(self::escape($shortened)) > $limit) {
            $length = (int)floor($length * 0.9);
            $shortened = rtrim(mb_substr($text, 0, $length)) . '…';
        }

        return $shortened;
    }

    /**
     * @return array{type: 'plain_text', text: string, emoji: false}
     */
    private static function plainText(string $text): array
    {
        return ['type' => 'plain_text', 'text' => self::escape($text), 'emoji' => false];
    }

    /**
     * @return array{type: 'mrkdwn', text: string}
     */
    private static function mrkdwn(string $text): array
    {
        return ['type' => 'mrkdwn', 'text' => $text];
    }

    private static function link(string $url, string $label): string
    {
        return '<' . str_replace('|', '%7C', self::escape($url)) . '|' . self::escape(str_replace('|', '/', $label)) . '>';
    }

    /**
     * TYPO3 13 has no ICU messages: the labels use sprintf placeholders, filled in the order of $arguments.
     *
     * @param array<string, int|string> $arguments
     */
    private function translate(LanguageService $languageService, string $key, array $arguments = []): string
    {
        return vsprintf($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:' . $key), $arguments);
    }
}
