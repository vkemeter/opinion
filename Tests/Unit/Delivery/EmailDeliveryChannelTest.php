<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Unit\Delivery;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locales;
use TYPO3\CMS\Core\Mail\MailerInterface;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;
use Vkemeter\Opinion\Delivery\EmailDeliveryChannel;
use Vkemeter\Opinion\Domain\Severity;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Formatting\ConfiguredLabels;
use Vkemeter\Opinion\Formatting\DataFlattener;
use Vkemeter\Opinion\Link\LinkableHosts;
use Vkemeter\Opinion\Storage\ScreenshotStorage;
use Vkemeter\Opinion\Storage\ScreenshotStorageLocation;
use Vkemeter\Opinion\Storage\ScreenshotStorageResolver;

final class EmailDeliveryChannelTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, string, string, 3?: int}>
     */
    public static function subjectDataProvider(): iterable
    {
        yield 'short message' => ['[Opinion]', 'Image is cropped.', '[Opinion] #123 [Bug/high] Image is cropped.'];
        yield 'whitespace is collapsed' => ['[Opinion]', "Image\n\nis   cropped.", '[Opinion] #123 [Bug/high] Image is cropped.'];
        yield 'long message is cut after 60 characters' => [
            '[Opinion]',
            str_repeat('ä', 70),
            '[Opinion] #123 [Bug/high] ' . str_repeat('ä', 60) . '…',
        ];
        yield 'empty prefix' => ['', 'Image is cropped.', '#123 [Bug/high] Image is cropped.'];
        yield 'not stored yet' => ['[Opinion]', 'Image is cropped.', '[Opinion] [Bug/high] Image is cropped.', 0];
    }

    /**
     * Scenario: Subject
     * Scenario: Long message
     */
    #[Test]
    #[DataProvider('subjectDataProvider')]
    public function buildSubjectContainsPrefixUidCategorySeverityAndMessageStart(string $prefix, string $message, string $expected, int $feedbackUid = 123): void
    {
        $subject = $this->createChannel()->buildSubject(
            new Submission($message, 'bug', Severity::High, Source::Frontend, 1, new \DateTimeImmutable(), feedbackUid: $feedbackUid),
            new OpinionConfiguration(true, ['team@example.com'], $prefix, 180),
            'Bug',
        );

        self::assertSame($expected, $subject);
    }

    /**
     * Scenario: Missing recipients
     */
    #[Test]
    public function deliverFailsWithoutRecipients(): void
    {
        $result = $this->createChannel()->deliver(
            new Submission('Image is cropped.', 'bug', Severity::High, Source::Frontend, 1, new \DateTimeImmutable()),
            null,
            new OpinionConfiguration(true, [], '[Opinion]', 180),
        );

        self::assertFalse($result->success);
        self::assertSame('email', $result->channel);
    }

    private function createChannel(): EmailDeliveryChannel
    {
        // No screenshot is delivered here, so the storage is never asked
        return new EmailDeliveryChannel(
            self::createStub(MailerInterface::class),
            new DataFlattener(),
            new ScreenshotStorage(new ScreenshotStorageResolver(self::createStub(StorageRepository::class), new ScreenshotStorageLocation())),
            new LinkableHosts(self::createStub(SiteFinder::class)),
            new ConfiguredLabels(self::createStub(LanguageServiceFactory::class), self::createStub(Locales::class)),
        );
    }
}
