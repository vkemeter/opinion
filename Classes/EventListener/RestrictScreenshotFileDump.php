<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Resource\Event\ModifyFileDumpEvent;
use Vkemeter\Opinion\Storage\ScreenshotStorageResolver;

/**
 * The dumpFile URL of a non-public file is only protected by its HMAC, and the eID runs before the
 * backend user is authenticated. Screenshots and their processed variants are therefore never
 * served through it; the feedback module delivers them.
 */
#[AsEventListener('opinion/restrict-screenshot-file-dump')]
final readonly class RestrictScreenshotFileDump
{
    public function __construct(
        private ScreenshotStorageResolver $storageResolver,
    ) {}

    public function __invoke(ModifyFileDumpEvent $event): void
    {
        if ($this->storageResolver->contains($event->getFile())) {
            $event->setResponse(new Response(statusCode: 403));
        }
    }
}
