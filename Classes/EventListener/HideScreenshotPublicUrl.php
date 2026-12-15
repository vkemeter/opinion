<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Resource\Event\GeneratePublicUrlForResourceEvent;
use Vkemeter\Opinion\Storage\ScreenshotStorageResolver;

/**
 * Screenshots and videos have no URL outside the feedback module: the file dump answers 403 anyway.
 * An empty URL (null would fall back to the file dump) makes the Filelist leave out the thumbnail
 * and the preview instead of showing a broken image.
 */
#[AsEventListener('opinion/hide-screenshot-public-url')]
final readonly class HideScreenshotPublicUrl
{
    public function __construct(
        private ScreenshotStorageResolver $storageResolver,
    ) {}

    public function __invoke(GeneratePublicUrlForResourceEvent $event): void
    {
        if ($this->storageResolver->contains($event->getResource())) {
            $event->setPublicUrl('');
        }
    }
}
