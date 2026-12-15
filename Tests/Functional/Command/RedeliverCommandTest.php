<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Functional\Command;

use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Container;
use TYPO3\CMS\Core\Console\CommandRegistry;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Vkemeter\Opinion\Domain\DeliveryStatus;
use Vkemeter\Opinion\Domain\Severity;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Repository\FeedbackRepository;

final class RedeliverCommandTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['adminpanel', 'setup'];

    protected array $testExtensionsToLoad = ['vkemeter/opinion'];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'opinion' => ['enabled' => '1', 'recipients' => 'team@example.com', 'subjectPrefix' => '[Opinion]', 'redeliverMaxAttempts' => '3'],
        ],
        'MAIL' => ['transport' => 'null'],
    ];

    /** @var array<string, int> */
    private array $feedbackUids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->feedbackUids = [
            'failed' => $this->addFeedback('-1 hour', DeliveryStatus::Failed, 1),
            'pending' => $this->addFeedback('-1 hour', null, 0),
            'sent' => $this->addFeedback('-1 hour', DeliveryStatus::Sent, 1),
            'recent' => $this->addFeedback('-2 minutes', DeliveryStatus::Failed, 1),
            'givenUp' => $this->addFeedback('-1 hour', DeliveryStatus::Failed, 3),
        ];
    }

    /**
     * Scenario: Retry after outage
     * Scenario: Attempt limit
     * Scenario: Young record
     */
    #[Test]
    public function deliversFailedAndPendingFeedbackAgain(): void
    {
        $tester = $this->runCommand([]);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertStringContainsString('Delivered 2 feedback record(s).', $tester->getDisplay());

        $record = $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['failed']);
        self::assertSame('sent', $record['delivery_status'] ?? null);
        self::assertSame(2, (int)($record['delivery_attempts'] ?? 0));
        self::assertMatchesRegularExpression('/^email: FAILED Connection refused\n\[\d{4}-\d\d\-\d\d \d\d:\d\d\] email: OK sent to team@example.com$/', (string)($record['delivery_log'] ?? ''));
        self::assertSame('sent', $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['pending'])['delivery_status'] ?? null);

        // Too young, already sent, or out of attempts
        foreach (['recent', 'givenUp'] as $key) {
            self::assertSame('failed', $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids[$key])['delivery_status'] ?? null, $key);
        }
        self::assertSame(1, (int)($this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['sent'])['delivery_attempts'] ?? 0));
    }

    /**
     * Scenario: Young record
     */
    #[Test]
    public function minAgeOptionIncludesYoungerFeedback(): void
    {
        self::assertStringContainsString('Delivered 3 feedback record(s).', $this->runCommand(['--min-age' => '0'])->getDisplay());
    }

    /**
     * Requirement: Redelivery command (--dry-run only reports)
     */
    #[Test]
    public function dryRunDeliversNothing(): void
    {
        $tester = $this->runCommand(['--dry-run' => true]);

        self::assertStringContainsString(sprintf('Would deliver 2 feedback record(s) again: %d, %d.', $this->feedbackUids['failed'], $this->feedbackUids['pending']), $tester->getDisplay());
        self::assertSame('failed', $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['failed'])['delivery_status'] ?? null);
    }

    /**
     * Requirement: Redelivery command (exits non-zero when a record is still undelivered)
     */
    #[Test]
    public function failingDeliveryIsReported(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['opinion']['recipients'] = '';

        $tester = $this->runCommand([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Delivered 0 of 2 feedback record(s).', $tester->getDisplay());
        self::assertSame(2, (int)($this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['failed'])['delivery_attempts'] ?? 0));
    }

    /**
     * Scenario: Limit reached for a corrupt record
     */
    #[Test]
    public function feedbackThatCannotBeRebuiltStopsFailingAtTheAttemptLimit(): void
    {
        $uid = $this->addFeedback('-1 hour', DeliveryStatus::Failed, 2);
        $this->get(ConnectionPool::class)->getConnectionForTable(FeedbackRepository::TABLE)->update(FeedbackRepository::TABLE, ['severity' => 'urgent'], ['uid' => $uid]);

        self::assertSame(Command::FAILURE, $this->runCommand([])->getStatusCode());
        self::assertSame(3, (int)($this->get(FeedbackRepository::class)->findByUid($uid)['delivery_attempts'] ?? 0));

        // redeliverMaxAttempts = 3 reached, the record is skipped from now on
        self::assertSame(Command::SUCCESS, $this->runCommand([])->getStatusCode());
        self::assertSame(3, (int)($this->get(FeedbackRepository::class)->findByUid($uid)['delivery_attempts'] ?? 0));
    }

    /**
     * Scenario: All channels disabled
     */
    #[Test]
    public function skippedFeedbackIsNotDeliveredAgain(): void
    {
        $uid = $this->addFeedback('-1 hour', DeliveryStatus::Skipped, 1);

        self::assertStringContainsString('Delivered 2 feedback record(s).', $this->runCommand([])->getDisplay());
        $record = $this->get(FeedbackRepository::class)->findByUid($uid);
        self::assertSame('skipped', $record['delivery_status'] ?? null);
        self::assertSame(1, (int)($record['delivery_attempts'] ?? 0));
    }

    /**
     * Scenario: All channels disabled
     */
    #[Test]
    public function disabledEmailChannelSkipsTheFeedback(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['opinion']['disabledDeliveryChannels'] = 'email';

        $this->runCommand([]);

        $record = $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['failed']);
        self::assertSame('skipped', $record['delivery_status'] ?? null);
        self::assertStringEndsWith('no delivery channel enabled', (string)($record['delivery_log'] ?? ''));
        // Not selected again by later runs
        self::assertStringContainsString('Delivered 0 feedback record(s).', $this->runCommand([])->getDisplay());
    }

    /**
     * Scenario: Attempt limit
     */
    #[Test]
    public function attemptLimitZeroRetriesWithoutLimit(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['opinion']['redeliverMaxAttempts'] = '0';

        self::assertStringContainsString('Delivered 3 feedback record(s).', $this->runCommand([])->getDisplay(), 'also the record with 3 attempts');
        self::assertSame('sent', $this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['givenUp'])['delivery_status'] ?? null);
    }

    /**
     * Scenario: Oldest first
     */
    #[Test]
    public function recordsAreDeliveredOldestFirst(): void
    {
        // Imported later, but created before all other records
        $oldest = $this->addFeedback('-3 hours', DeliveryStatus::Failed, 1);

        $display = $this->runCommand(['--dry-run' => true])->getDisplay();

        self::assertStringContainsString(sprintf('again: %d, %d, %d.', $oldest, $this->feedbackUids['failed'], $this->feedbackUids['pending']), $display);
    }

    /**
     * Scenario: Retry after outage
     */
    #[Test]
    public function appendedLogLineCarriesTheTimeOfTheRun(): void
    {
        $container = $this->getContainer();
        self::assertInstanceOf(Container::class, $container);
        $container->set(ClockInterface::class, new MockClock(new \DateTimeImmutable('+1 day')->setTime(3, 4)));

        $this->runCommand([]);

        self::assertStringEndsWith(sprintf('[%s] email: OK sent to team@example.com', new \DateTimeImmutable('+1 day')->format('Y-m-d') . ' 03:04'), (string)($this->get(FeedbackRepository::class)->findByUid($this->feedbackUids['failed'])['delivery_log'] ?? ''));
    }

    /**
     * Requirement: Redelivery command (--min-age in minutes)
     */
    #[Test]
    public function invalidMinAgeIsRejected(): void
    {
        self::assertSame(Command::INVALID, $this->runCommand(['--min-age' => 'soon'])->getStatusCode());
    }

    /**
     * Requirement: Cleanup summary, errors and scheduling / Redelivery command (selectable as Scheduler task)
     */
    #[Test]
    public function commandIsSchedulable(): void
    {
        self::assertArrayHasKey('opinion:redeliver', iterator_to_array($this->get(CommandRegistry::class)->getSchedulableCommands()));
    }

    /**
     * Scenario: Sent channel not repeated
     */
    #[Test]
    public function sentChannelIsNotDeliveredAgain(): void
    {
        $repository = $this->get(FeedbackRepository::class);
        $uid = $this->feedbackUids['failed'];
        $repository->updateDeliveryStatus($uid, DeliveryStatus::Failed, 'email: OK sent', ['email' => 'sent', 'jira' => 'failed']);

        $this->runCommand([]);

        $record = $repository->findByUid($uid) ?? [];
        self::assertSame('sent', $record['delivery_status'] ?? null, 'the channel that no longer exists is skipped');
        self::assertSame(['email' => DeliveryStatus::Sent, 'jira' => DeliveryStatus::Skipped], FeedbackRepository::deliveryChannelsOf($record));
        self::assertSame(1, substr_count((string)($record['delivery_log'] ?? ''), 'email: OK'), 'no second email');
    }

    /**
     * @param array<string, string|bool> $input
     */
    private function runCommand(array $input): CommandTester
    {
        $tester = new CommandTester($this->get(CommandRegistry::class)->get('opinion:redeliver'));
        $tester->execute($input);

        return $tester;
    }

    private function addFeedback(string $age, ?DeliveryStatus $status, int $attempts): int
    {
        $repository = $this->get(FeedbackRepository::class);
        $uid = $repository->add(new Submission(
            message: 'The teaser image is cropped.',
            category: 'bug',
            severity: Severity::Normal,
            source: Source::Frontend,
            backendUserUid: 1,
            createdAt: new \DateTimeImmutable($age),
            systemInfo: ['backendUser' => ['username' => 'admin', 'email' => 'admin@example.com']],
        ), null);
        for ($attempt = 0; $attempt < $attempts && $status !== null; $attempt++) {
            $repository->updateDeliveryStatus($uid, $status, $status === DeliveryStatus::Failed ? 'email: FAILED Connection refused' : 'email: OK');
        }

        return $uid;
    }
}
