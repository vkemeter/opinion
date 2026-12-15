<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Storage;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Core\Resource\Processing\ProcessorInterface;
use TYPO3\CMS\Core\Resource\Processing\TaskInterface;

/**
 * Creates no thumbnails of screenshots: every processing task of the screenshot storage uses the
 * original, so the processing folder gets no copies of them. Registered first in ext_localconf.php.
 */
#[Autoconfigure(public: true)]
final readonly class ScreenshotPreviewProcessor implements ProcessorInterface
{
    public function __construct(
        private ScreenshotStorageResolver $storageResolver,
    ) {}

    public function canProcessTask(TaskInterface $task): bool
    {
        return $this->storageResolver->contains($task->getSourceFile());
    }

    public function processTask(TaskInterface $task): void
    {
        $task->setExecuted(true);
        $task->getTargetFile()->setUsesOriginalFile();
    }
}
