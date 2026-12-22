<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Functional\Reaction;

use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Http\Application;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Crypto\PasswordHashing\PasswordHashFactory;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Reactions\Model\ReactionInstruction;
use TYPO3\CMS\Reactions\ReactionRegistry;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Vkemeter\Opinion\Configuration\ConfigurationProviderInterface;
use Vkemeter\Opinion\Domain\DeliveryStatus;
use Vkemeter\Opinion\Domain\Severity;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Reaction\SetFeedbackStatusReaction;
use Vkemeter\Opinion\Repository\ConversationRepository;
use Vkemeter\Opinion\Repository\FeedbackRepository;
use Vkemeter\Opinion\Tests\Functional\Fixtures\CollectingLogger;

final class SetFeedbackStatusReactionTest extends FunctionalTestCase
{
    private const string SECRET = 'a-secret-of-the-ticket-system-0123456789';

    private const string IDENTIFIER = '5b1e3f9c-2d4a-4c8e-9f1a-7b6d5e4c3a21';

    protected array $coreExtensionsToLoad = ['adminpanel', 'setup', 'reactions'];

    protected array $testExtensionsToLoad = ['vkemeter/opinion'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'opinion' => ['enabled' => '1', 'recipients' => 'team@example.com', 'statuses' => 'new,in_progress,closed'],
        ],
        'MAIL' => ['transport' => 'null'],
    ];

    private CollectingLogger $logger;

    private int $feedbackUid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logger = new CollectingLogger();
        $this->feedbackUid = $this->get(FeedbackRepository::class)->add(
            new Submission('The teaser image is cropped.', 'bug', Severity::Normal, Source::Frontend, 1, new \DateTimeImmutable()),
            null,
        );
    }

    /**
     * Requirement: Reaction type for the status (Reactions installed)
     */
    #[Test]
    public function reactionTypeAndMappingFieldAreAvailable(): void
    {
        self::assertInstanceOf(SetFeedbackStatusReaction::class, $this->get(ReactionRegistry::class)->getReactionByType('opinion-feedback-status'));
        $tca = $GLOBALS['TCA']['sys_reaction'];
        self::assertContains('opinion-feedback-status', array_column($tca['columns']['reaction_type']['config']['items'], 'value'));
        self::assertStringContainsString('tx_opinion_status_map', $tca['types']['opinion-feedback-status']['showitem']);
        self::assertArrayHasKey('tx_opinion_status_map', $tca['columns']);
    }

    /**
     * Requirement: Request to the reaction (Status set)
     */
    #[Test]
    public function statusIsSet(): void
    {
        $response = $this->react(['uid' => $this->feedbackUid, 'status' => 'closed']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['success' => true, 'uid' => $this->feedbackUid, 'status' => 'closed'], json_decode((string)$response->getBody(), true));
        self::assertSame('closed', $this->record()['status']);
        self::assertContains('Reaction "Jira" set the status of feedback ' . $this->feedbackUid . ' from new to closed', $this->logger->messages('info'));
    }

    /**
     * Requirement: Request to the reaction (Malformed body)
     */
    #[Test]
    public function malformedBodyIsRejected(): void
    {
        foreach ([[], ['status' => 'closed'], ['uid' => 0, 'status' => 'closed'], ['uid' => 'abc', 'status' => 'closed'], ['uid' => $this->feedbackUid], ['uid' => $this->feedbackUid, 'status' => ['closed']]] as $payload) {
            self::assertSame(400, $this->react($payload)->getStatusCode(), (string)json_encode($payload));
        }
        self::assertSame('new', $this->record()['status']);
    }

    /**
     * Requirement: Status mapping per reaction (Mapped name, Two ticket systems)
     */
    #[Test]
    public function mappedNameIsMatchedCaseInsensitively(): void
    {
        self::assertSame(422, $this->react(['uid' => $this->feedbackUid, 'status' => 'Done'], 'Resolved=closed')->getStatusCode());
        self::assertSame('new', $this->record()['status']);

        self::assertSame(200, $this->react(['uid' => $this->feedbackUid, 'status' => 'in progress'], "Done=closed\nIn Progress=in_progress")->getStatusCode());
        self::assertSame('in_progress', $this->record()['status']);
    }

    /**
     * Requirement: Status mapping per reaction (Mapping to an unknown status)
     * Requirement: Configured status accepted directly (Unknown status)
     */
    #[Test]
    public function unknownStatusIsRejectedAndLogged(): void
    {
        self::assertSame(422, $this->react(['uid' => $this->feedbackUid, 'status' => 'Done'], 'Done=finished')->getStatusCode());
        self::assertSame(422, $this->react(['uid' => $this->feedbackUid, 'status' => 'Backlog'])->getStatusCode());

        self::assertSame('new', $this->record()['status']);
        self::assertStringContainsString('feedback ' . $this->feedbackUid . ': The status is neither mapped nor configured.', $this->logger->messages('warning')[0]);
    }

    /**
     * Requirement: Configured status accepted directly (Configured value without mapping, Mapping wins)
     */
    #[Test]
    public function configuredValueIsUsedUnlessMapped(): void
    {
        $this->react(['uid' => $this->feedbackUid, 'status' => 'closed']);
        self::assertSame('closed', $this->record()['status']);

        $this->react(['uid' => $this->feedbackUid, 'status' => 'new'], 'new=in_progress');
        self::assertSame('in_progress', $this->record()['status']);
    }

    /**
     * Requirement: Unknown feedback
     */
    #[Test]
    public function unknownFeedbackIsRejected(): void
    {
        self::assertSame(404, $this->react(['uid' => $this->feedbackUid + 1, 'status' => 'closed'])->getStatusCode());
    }

    /**
     * Requirement: Effect of a webhook status change (No delivery, Same status)
     */
    #[Test]
    public function statusChangeLeavesDeliveryAndConversationAlone(): void
    {
        $this->get(FeedbackRepository::class)->updateDeliveryStatus($this->feedbackUid, DeliveryStatus::Failed, 'Mail transport failed');
        $this->react(['uid' => $this->feedbackUid, 'status' => 'closed']);

        $record = $this->record();
        self::assertSame('closed', $record['status']);
        self::assertSame(DeliveryStatus::Failed->value, $record['delivery_status']);
        self::assertSame(0, $this->get(ConversationRepository::class)->countByFeedback($this->feedbackUid));

        $this->get(ConnectionPool::class)->getConnectionForTable(FeedbackRepository::TABLE)->update(FeedbackRepository::TABLE, ['tstamp' => 1], ['uid' => $this->feedbackUid]);
        self::assertSame(200, $this->react(['uid' => $this->feedbackUid, 'status' => 'closed'])->getStatusCode());
        self::assertSame(1, (int)$this->record()['tstamp']);
    }

    /**
     * Requirement: Request to the reaction, Secret and record checked first, Secret kept secret
     */
    #[Test]
    public function requestThroughTheBackendWithoutSession(): void
    {
        $this->insertReaction(disabled: false);

        $response = $this->post(self::SECRET, ['uid' => $this->feedbackUid, 'status' => 'closed']);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('closed', $this->record()['status']);

        $response = $this->post(self::SECRET, ['uid' => $this->feedbackUid, 'status' => 'Backlog']);
        self::assertSame(422, $response->getStatusCode());
        self::assertStringNotContainsString(self::SECRET, (string)$response->getBody());

        self::assertSame(401, $this->post('wrong', ['uid' => $this->feedbackUid, 'status' => 'new'])->getStatusCode());
        self::assertSame('closed', $this->record()['status']);
    }

    /**
     * Requirement: Secret and record checked first (Disabled reaction)
     */
    #[Test]
    public function disabledReactionChangesNothing(): void
    {
        $this->insertReaction(disabled: true);

        self::assertSame(404, $this->post(self::SECRET, ['uid' => $this->feedbackUid, 'status' => 'closed'])->getStatusCode());
        self::assertSame('new', $this->record()['status']);
    }

    /**
     * @param array<mixed> $payload
     */
    private function react(array $payload, string $statusMap = ''): ResponseInterface
    {
        $reaction = new SetFeedbackStatusReaction($this->get(ConfigurationProviderInterface::class), $this->get(FeedbackRepository::class), $this->logger);

        return $reaction->react(new ServerRequest(), $payload, new ReactionInstruction(['uid' => 1, 'name' => 'Jira', 'tx_opinion_status_map' => $statusMap]));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function post(string $secret, array $payload): ResponseInterface
    {
        $path = '/typo3/reaction/' . self::IDENTIFIER;
        $body = new Stream('php://temp', 'rw');
        $body->write((string)json_encode($payload));
        $request = new ServerRequest('https://example.com' . $path, 'POST', $body, ['x-api-key' => $secret, 'content-type' => 'application/json'], [
            'HTTP_HOST' => 'example.com',
            'HTTPS' => 'on',
            'SCRIPT_NAME' => '/index.php',
            'REQUEST_URI' => $path,
            'REMOTE_ADDR' => '127.0.0.1',
        ])->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
        $request = $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));

        return $this->get(Application::class)->handle($request);
    }

    private function insertReaction(bool $disabled): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('sys_reaction')->insert('sys_reaction', [
            'reaction_type' => SetFeedbackStatusReaction::getType(),
            'name' => 'Jira',
            'identifier' => self::IDENTIFIER,
            'secret' => $this->get(PasswordHashFactory::class)->getDefaultHashInstance('BE')->getHashedPassword(self::SECRET),
            'disabled' => (int)$disabled,
            'tx_opinion_status_map' => '',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function record(): array
    {
        return $this->get(FeedbackRepository::class)->findByUid($this->feedbackUid) ?? [];
    }
}
