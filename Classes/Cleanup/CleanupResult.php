<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Cleanup;

final readonly class CleanupResult
{
    /**
     * @param int $files including $orphanedFiles
     * @param list<string> $errors
     * @param int $orphanedFiles files of the storage that no feedback references
     */
    public function __construct(
        public int $records,
        public int $files,
        public int $messages,
        public array $errors,
        public int $orphanedFiles = 0,
    ) {}
}
