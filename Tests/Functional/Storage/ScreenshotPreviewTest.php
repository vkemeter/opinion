<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Tests\Functional\Storage;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Vkemeter\Opinion\Storage\ScreenshotStorage;
use Vkemeter\Opinion\Storage\ScreenshotStorageInstaller;

final class ScreenshotPreviewTest extends FunctionalTestCase
{
    private const string PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    protected array $coreExtensionsToLoad = ['adminpanel', 'setup'];

    protected array $testExtensionsToLoad = ['vkemeter/opinion'];

    protected function setUp(): void
    {
        parent::setUp();
        GeneralUtility::rmdir(Environment::getVarPath() . '/opinion', true);
        $this->get(ScreenshotStorageInstaller::class)->install();
    }

    /**
     * Scenario: Folder of captures
     */
    #[Test]
    public function screenshotsAndVideosHaveNoPublicUrl(): void
    {
        $screenshot = $this->get(ScreenshotStorage::class)->store(self::png(), 'png', new \DateTimeImmutable());
        $video = $this->get(ScreenshotStorage::class)->store("\x00\x00\x00\x18ftypisom", 'mp4', new \DateTimeImmutable());

        self::assertSame('', $screenshot->getPublicUrl());
        self::assertSame('', $video->getPublicUrl());
    }

    /**
     * Scenario: Processing folder stays empty
     */
    #[Test]
    public function thumbnailOfAScreenshotUsesTheOriginalAndWritesNoFile(): void
    {
        $screenshot = $this->get(ScreenshotStorage::class)->store(self::png(), 'png', new \DateTimeImmutable());

        $thumbnail = $screenshot->process(ProcessedFile::CONTEXT_IMAGECROPSCALEMASK, ['maxWidth' => 64, 'maxHeight' => 64]);

        self::assertTrue($thumbnail->usesOriginalFile());
        self::assertSame('', $thumbnail->getPublicUrl() ?? '');
        self::assertSame([], glob(Environment::getVarPath() . '/opinion/_processed_/*/*/*'));
    }

    /**
     * Scenario: Other storages
     */
    #[Test]
    public function filesOfOtherStoragesKeepTheirUrl(): void
    {
        GeneralUtility::mkdir_deep($this->instancePath . '/fileadmin/');
        $storageRepository = $this->get(StorageRepository::class);
        $storage = $storageRepository->findByUid($storageRepository->createLocalStorage('fileadmin', 'fileadmin/', 'relative'));
        self::assertNotNull($storage);
        $temporaryFile = GeneralUtility::tempnam('opinion_test_', '.png');
        file_put_contents($temporaryFile, self::png());
        $file = $storage->addFile($temporaryFile, $storage->getRootLevelFolder(false), 'public.png');

        self::assertStringEndsWith('fileadmin/public.png', (string)$file->getPublicUrl());
    }

    private static function png(): string
    {
        return base64_decode(self::PNG_BASE64, true);
    }
}
