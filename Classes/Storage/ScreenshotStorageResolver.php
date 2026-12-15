<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Storage;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;
use TYPO3\CMS\Core\Resource\ResourceInterface;
use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;

final readonly class ScreenshotStorageResolver
{
    public function __construct(
        private StorageRepository $storageRepository,
        private ScreenshotStorageLocation $location,
    ) {}

    public function findStorage(): ?ResourceStorage
    {
        foreach ($this->storageRepository->findByStorageType('Local') as $storage) {
            if ($this->location->matches($storage->getConfiguration())) {
                return $storage;
            }
        }

        return null;
    }

    /**
     * Whether the file, or the original of a processed file or file reference, lies in the screenshot storage.
     */
    public function contains(ResourceInterface $resource): bool
    {
        $file = match (true) {
            $resource instanceof File => $resource,
            $resource instanceof ProcessedFile, $resource instanceof FileReference => $resource->getOriginalFile(),
            default => null,
        };
        if ($file === null) {
            return false;
        }
        $storage = $this->findStorage();

        return $storage !== null && $file->getStorage()->getUid() === $storage->getUid();
    }
}
