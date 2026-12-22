<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Functional\Delivery;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;
use Vkemeter\Opinion\Delivery\DeliveryResult;
use Vkemeter\Opinion\Delivery\SlackDeliveryChannel;
use Vkemeter\Opinion\Domain\DeliveryStatus;
use Vkemeter\Opinion\Domain\Severity;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Processing\SubmissionProcessor;
use Vkemeter\Opinion\Redelivery\Redeliverer;
use Vkemeter\Opinion\Repository\FeedbackRepository;

final class SlackDeliveryChannelTest extends FunctionalTestCase
{
    private const string WEBHOOK_URL = 'https://hooks.slack.com/services/T0SECRET/B0SECRET/xSECRETx';

    protected array $coreExtensionsToLoad = ['adminpanel', 'setup'];

    protected array $testExtensionsToLoad = ['vkemeter/opinion'];

    protected array $configurationToUseInTestInstance = [
        'MAIL' => ['transport' => 'null', 'defaultMailFromAddress' => 'noreply@example.com'],
    ];

    /** @var list<array{request: RequestInterface, options: array<string, mixed>}> */
    private array $requests = [];

    /**
     * Scenario: Feedback posted to Slack
     * Scenario: Bug report
     * Scenario: Feedback with screenshot and video
     */
    #[Test]
    public function postsTheFeedbackWithoutFiles(): void
    {
        $this->respondWith(new Response(200, [], 'ok'));
        $this->get(SiteWriter::class)->write('main', ['rootPageId' => 1, 'base' => 'https://example.com/', 'languages' => [['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/']]]);

        $result = $this->deliver($this->createSubmission(clientInfo: ['url' => 'https://example.com/news']));

        self::assertTrue($result->success);
        self::assertSame('posted to Slack', $result->message);
        self::assertCount(1, $this->requests);
        ['request' => $request, 'options' => $options] = $this->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame(self::WEBHOOK_URL, (string)$request->getUri());
        self::assertSame(10, $options['timeout'] ?? null);
        $body = (string)$request->getBody();
        $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        self::assertSame('#42 [Bug/high] The teaser image is cropped', $payload['text']);
        self::assertSame('#42 [Bug/high] The teaser image is cropped', $payload['blocks'][0]['text']['text']);
        self::assertSame('The teaser image is cropped', $payload['blocks'][1]['text']['text']);
        self::assertSame(['From: Jane Doe', '2 pin(s)'], array_column($payload['blocks'][2]['elements'], 'text'));
        self::assertSame('<https://example.com/news|https://example.com/news>', $payload['blocks'][3]['text']['text']);
        self::assertSame('<https://example.com/typo3/module/opinion/feedback/show?uid=42|Open in the backend>', $payload['blocks'][4]['text']['text']);
        self::assertStringNotContainsString('jane@example.com', $body);
        self::assertStringNotContainsString('fileadmin', $body);
        self::assertStringNotContainsString('"image"', $body);
    }

    /**
     * Scenario: Mention in the message
     * Scenario: Foreign host
     * Scenario: Backend URL unknown
     */
    #[Test]
    public function escapesUserTextAndLinksOnlyOwnHosts(): void
    {
        $this->respondWith(new Response(200));

        $this->deliver($this->createSubmission(
            message: '<!channel> please look at <https://evil.example|this>',
            clientInfo: ['url' => 'https://evil.example/login`x'],
            backendUrl: '',
        ));

        $body = (string)$this->requests[0]['request']->getBody();
        $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        self::assertSame('&lt;!channel&gt; please look at &lt;https://evil.example|this&gt;', $payload['blocks'][1]['text']['text']);
        self::assertSame('plain_text', $payload['blocks'][1]['text']['type']);
        self::assertSame('`https://evil.example/login%60x`', $payload['blocks'][3]['text']['text']);
        self::assertStringNotContainsString('Open in the backend', $body);
        self::assertStringNotContainsString('link_names', $body);
    }

    /**
     * Scenario: Revoked webhook
     * Scenario: Network error
     * Scenario: Timeout
     * Requirement: Slack webhook URL kept secret
     */
    #[Test]
    public function failuresNameTheProblemWithoutTheWebhookUrl(): void
    {
        $this->respondWith(new Response(404, [], 'no_team'));
        $revoked = $this->deliver($this->createSubmission());
        self::assertFalse($revoked->success);
        self::assertSame('HTTP 404', $revoked->message);

        $this->respondWith(static fn(RequestInterface $request) => new ConnectException('cURL error 6: Could not resolve host for ' . $request->getUri(), $request));
        $result = $this->deliver($this->createSubmission());
        self::assertFalse($result->success);
        self::assertSame('connection failed or timed out', $result->message);
        self::assertStringNotContainsString('SECRET', $result->message);

        $this->respondWith(static fn(RequestInterface $request) => new \InvalidArgumentException('Unable to parse URI: ' . $request->getUri(), 1797358063));
        $result = $this->deliver($this->createSubmission());
        self::assertSame('request failed (InvalidArgumentException)', $result->message);
        self::assertFalse($this->requests[2]['options']['allow_redirects'] ?? true, 'redirects are not followed');
    }

    /**
     * Scenario: Plain HTTP
     * Scenario: Switched on without URL
     */
    #[Test]
    public function onlyHttpsUrlsArePosted(): void
    {
        $this->respondWith(new Response(200));

        $result = $this->deliver($this->createSubmission(), 'http://hooks.slack.com/services/T0SECRET/B0/x');

        self::assertFalse($result->success);
        self::assertStringNotContainsString('SECRET', $result->message);
        self::assertStringContainsString('invalid webhook URL', $result->message);
        self::assertStringContainsString('invalid webhook URL', $this->deliver($this->createSubmission(), '')->message);
        self::assertSame([], $this->requests);
    }

    /**
     * Scenario: Email sent, Slack failed
     * Scenario: Redelivery
     * Scenario: Only Slack would be left
     */
    #[Test]
    public function slackAndEmailRunSideBySideAndARetryPostsOnlyToSlack(): void
    {
        $this->respondWith(new Response(500));
        $configuration = new OpinionConfiguration(true, ['team@example.com'], '[Opinion]', 180, slackWebhookUrl: self::WEBHOOK_URL);
        $processor = $this->get(SubmissionProcessor::class);

        $first = $processor->process($this->createSubmission(), $configuration);

        self::assertSame(DeliveryStatus::Failed, $first->status);
        $record = $this->get(FeedbackRepository::class)->findByUid($first->feedbackUid) ?? [];
        self::assertSame(['email' => DeliveryStatus::Sent, 'slack' => DeliveryStatus::Failed], FeedbackRepository::deliveryChannelsOf($record));
        self::assertStringContainsString('slack: FAILED HTTP 500', (string)($record['delivery_log'] ?? ''));

        $this->respondWith(new Response(200));
        $retry = $this->get(Redeliverer::class)->redeliver($first->feedbackUid, $configuration);

        self::assertSame(DeliveryStatus::Sent, $retry?->status);
        self::assertSame(['slack'], array_map(static fn(DeliveryResult $result): string => $result->channel, $retry->deliveryResults));
        $requestsSoFar = count($this->requests);

        $skipped = $processor->process($this->createSubmission(), new OpinionConfiguration(true, ['team@example.com'], '[Opinion]', 180, disabledDeliveryChannels: ['email', 'slack']));
        self::assertSame(DeliveryStatus::Skipped, $skipped->status);
        self::assertSame(2, $requestsSoFar, 'the failed and the retried post');
        self::assertCount($requestsSoFar, $this->requests, 'nothing posted while Slack is disabled');
    }

    /**
     * Answers every HTTP request of the Core request factory with $response, a Response or a closure returning one or an exception.
     */
    private function respondWith(Response|\Closure $response): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler']['opinion-test'] = fn(callable $next): \Closure => function (RequestInterface $request, array $options) use ($response) {
            $this->requests[] = ['request' => $request, 'options' => $options];
            $answer = $response instanceof \Closure ? $response($request) : $response;

            return $answer instanceof \Throwable ? Create::rejectionFor($answer) : Create::promiseFor($answer);
        };
    }

    private function deliver(Submission $submission, string $url = self::WEBHOOK_URL): DeliveryResult
    {
        return $this->get(SlackDeliveryChannel::class)->deliver(
            $submission,
            null,
            new OpinionConfiguration(true, [], '[Opinion]', 180, slackWebhookUrl: $url),
        );
    }

    /**
     * @param array<string, mixed> $clientInfo
     */
    private function createSubmission(string $message = 'The teaser image is cropped', array $clientInfo = [], string $backendUrl = 'https://example.com/typo3'): Submission
    {
        return new Submission(
            message: $message,
            category: 'bug',
            severity: Severity::High,
            source: Source::Backend,
            backendUserUid: 2,
            createdAt: new \DateTimeImmutable('2026-10-09 12:00:00'),
            clientInfo: $clientInfo,
            systemInfo: ['backendUser' => ['uid' => 2, 'username' => 'jane', 'realName' => 'Jane Doe', 'email' => 'jane@example.com']],
            backendUrl: $backendUrl,
            feedbackUid: 42,
            pins: [['number' => 1, 'comment' => 'here'], ['number' => 2, 'comment' => 'there']],
        );
    }
}
