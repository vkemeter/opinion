<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Cleanup;

use Psr\Clock\ClockInterface;
use TYPO3\CMS\Core\Resource\Exception\FileDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use Vkemeter\Opinion\Repository\ConversationRepository;
use Vkemeter\Opinion\Repository\FeedbackRepository;
use Vkemeter\Opinion\Storage\ScreenshotStorage;

/**
 * Deletes feedback records together with their screenshots and conversation, filtered by
 * age and processing status. A record is only removed after its screenshots are gone.
 * Afterwards it deletes captures that no record references and the folders left empty.
 */
final readonly class FeedbackCleaner
{
    /**
     * A submission stores its captures before its record; younger files may still get one.
     */
    private const int ORPHAN_MIN_AGE_SECONDS = 3600;

    public function __construct(
        private FeedbackRepository $feedbackRepository,
        private ScreenshotStorage $screenshotStorage,
        private ResourceFactory $resourceFactory,
        private ConversationRepository $conversationRepository,
        private ClockInterface $clock,
    ) {}

    /**
     * @param \DateTimeImmutable|null $createdBefore null = any age
     * @param list<string> $statuses only these processing statuses, [] = all
     */
    public function cleanup(?\DateTimeImmutable $createdBefore, bool $dryRun, array $statuses = []): CleanupResult
    {
        $records = 0;
        $files = 0;
        $messages = 0;
        $errors = [];

        foreach ($this->feedbackRepository->findUidsForCleanup($createdBefore?->getTimestamp(), $statuses) as $feedbackUid) {
            $fileUids = $this->feedbackRepository->findCaptureFileUids($feedbackUid);
            if ($dryRun) {
                $records++;
                $files += count($fileUids);
                $messages += $this->conversationRepository->countByFeedback($feedbackUid);
                continue;
            }

            try {
                foreach ($fileUids as $fileUid) {
                    try {
                        $this->screenshotStorage->delete($this->resourceFactory->getFileObject($fileUid));
                    } catch (FileDoesNotExistException) {
                        // Already gone, the reference is removed with the record
                    }
                    $files++;
                }
                $messages += $this->conversationRepository->removeByFeedback($feedbackUid);
                $this->feedbackRepository->remove($feedbackUid);
                $records++;
            } catch (\Throwable $exception) {
                $errors[] = sprintf('Feedback %d: %s', $feedbackUid, $exception->getMessage());
            }
        }

        $referenced = $this->feedbackRepository->findReferencedCaptureFileUids();
        $storedBefore = $this->clock->now()->getTimestamp() - self::ORPHAN_MIN_AGE_SECONDS;
        $orphans = $this->screenshotStorage->deleteOrphans(
            static fn(File $file): bool => !isset($referenced[$file->getUid()]) && $file->getModificationTime() < $storedBefore,
            $dryRun,
        );

        return new CleanupResult($records, $files + $orphans['files'], $messages, [...$errors, ...$orphans['errors']], $orphans['files']);
    }
}
