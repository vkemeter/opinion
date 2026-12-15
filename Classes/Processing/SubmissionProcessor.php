<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Processing;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Log\Channel;
use TYPO3\CMS\Core\Resource\File;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;
use Vkemeter\Opinion\Delivery\DeliveryChannelInterface;
use Vkemeter\Opinion\Delivery\DeliveryResult;
use Vkemeter\Opinion\Domain\DeliveryStatus;
use Vkemeter\Opinion\Domain\Submission;
use Vkemeter\Opinion\Repository\FeedbackRepository;
use Vkemeter\Opinion\Storage\ScreenshotStorage;

/**
 * Stores a submission first and delivers it afterwards, so a failing
 * delivery channel never loses feedback.
 */
final readonly class SubmissionProcessor
{
    /**
     * @param iterable<DeliveryChannelInterface> $deliveryChannels
     */
    public function __construct(
        private FeedbackRepository $feedbackRepository,
        private ScreenshotStorage $screenshotStorage,
        #[AutowireIterator('opinion.delivery_channel')]
        private iterable $deliveryChannels,
        #[Channel('opinion')]
        private LoggerInterface $logger,
        private ClockInterface $clock,
    ) {}

    /**
     * @throws \Vkemeter\Opinion\Exception\ScreenshotStorageException when the screenshot or video cannot be stored
     */
    public function process(Submission $submission, OpinionConfiguration $configuration): ProcessingResult
    {
        $screenshot = $submission->screenshot !== null
            ? $this->screenshotStorage->store($submission->screenshot->content, $submission->screenshot->type->getFileExtension(), $submission->createdAt)
            : null;
        $video = $submission->video !== null
            ? $this->screenshotStorage->store($submission->video->content, $submission->video->type->getFileExtension(), $submission->createdAt)
            : null;

        try {
            $feedbackUid = $this->feedbackRepository->add($submission, $screenshot, $video);
        } catch (\Throwable $exception) {
            foreach (array_filter([$screenshot, $video]) as $file) {
                $this->screenshotStorage->delete($file);
            }
            throw $exception;
        }

        return $this->deliverStored($feedbackUid, $submission->withStoredFeedback($feedbackUid, $video), $screenshot, $configuration);
    }

    /**
     * Delivers an already stored feedback and records the result per channel.
     *
     * Without stored channel statuses (first attempt, or a record from before they existed) every enabled
     * channel runs. With them, only the channels of the feedback run that have not been delivered yet:
     * channels are fixed at the first delivery, and a channel disabled or removed since becomes skipped.
     *
     * @param string|null $previousLog log of the earlier attempts when delivering again; the new results are appended with a timestamp
     * @param array<string, DeliveryStatus>|null $channels stored delivery status per channel identifier
     */
    public function deliverStored(int $feedbackUid, Submission $submission, ?File $screenshot, OpinionConfiguration $configuration, ?string $previousLog = null, ?array $channels = null): ProcessingResult
    {
        $results = [];
        $identifiers = [];
        $statuses = $channels ?? [];
        foreach ($this->deliveryChannels as $channel) {
            $identifier = $channel->getIdentifier();
            $identifiers[] = $identifier;
            if ($channels !== null && ($channels[$identifier] ?? DeliveryStatus::Sent) === DeliveryStatus::Sent) {
                continue;
            }
            if (in_array($identifier, $configuration->disabledDeliveryChannels, true)) {
                if ($channels !== null) {
                    $statuses[$identifier] = DeliveryStatus::Skipped;
                }
                continue;
            }
            $result = $this->deliver($channel, $submission, $screenshot, $configuration, $feedbackUid);
            $results[] = $result;
            $statuses[$identifier] = $result->success ? DeliveryStatus::Sent : DeliveryStatus::Failed;
        }
        foreach (array_diff_key($statuses, array_flip($identifiers)) as $identifier => $status) {
            if ($status !== DeliveryStatus::Sent) {
                $statuses[$identifier] = DeliveryStatus::Skipped;
            }
        }
        $unknownIdentifiers = array_diff($configuration->disabledDeliveryChannels, $identifiers);
        if ($unknownIdentifiers !== []) {
            $this->logger->warning('Unknown delivery channels in disabledDeliveryChannels: {identifiers}', ['identifiers' => implode(', ', $unknownIdentifiers)]);
        }

        $status = $this->determineStatus($statuses);
        $log = $results === [] ? ($channels === null ? 'no delivery channel enabled' : 'nothing left to deliver') : implode("\n", array_map(
            static fn(DeliveryResult $result): string => sprintf('%s: %s %s', $result->channel, $result->success ? 'OK' : 'FAILED', $result->message),
            $results,
        ));
        if ($previousLog !== null) {
            $log = ltrim($previousLog . "\n" . sprintf('[%s] ', $this->clock->now()->format('Y-m-d H:i')) . $log);
        }
        try {
            $this->feedbackRepository->updateDeliveryStatus($feedbackUid, $status, $log, array_map(static fn(DeliveryStatus $status): string => $status->value, $statuses));
        } catch (\Throwable $exception) {
            // The feedback is stored and delivered already; an error here would make the user send it again
            $this->logger->error('Delivery status {status} of feedback {uid} could not be stored: {message}', [
                'uid' => $feedbackUid,
                'status' => $status->value,
                'message' => $exception->getMessage(),
            ]);
        }

        return new ProcessingResult($feedbackUid, $status, $results);
    }

    private function deliver(DeliveryChannelInterface $channel, Submission $submission, ?File $screenshot, OpinionConfiguration $configuration, int $feedbackUid): DeliveryResult
    {
        try {
            $result = $channel->deliver($submission, $screenshot, $configuration);
        } catch (\Throwable $exception) {
            $result = DeliveryResult::failure($channel->getIdentifier(), $exception->getMessage());
        }

        if (!$result->success) {
            $this->logger->error('Delivery of feedback {uid} via {channel} failed: {message}', [
                'uid' => $feedbackUid,
                'channel' => $result->channel,
                'message' => $result->message,
            ]);
        }

        return $result;
    }

    /**
     * @param array<string, DeliveryStatus> $statuses
     */
    private function determineStatus(array $statuses): DeliveryStatus
    {
        if (in_array(DeliveryStatus::Failed, $statuses, true)) {
            return DeliveryStatus::Failed;
        }

        return in_array(DeliveryStatus::Sent, $statuses, true) ? DeliveryStatus::Sent : DeliveryStatus::Skipped;
    }
}
