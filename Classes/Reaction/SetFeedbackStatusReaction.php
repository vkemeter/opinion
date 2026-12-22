<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Reaction;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Log\Channel;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Reactions\Model\ReactionInstruction;
use TYPO3\CMS\Reactions\Reaction\ReactionInterface;
use Vkemeter\Opinion\Configuration\ConfigurationProviderInterface;
use Vkemeter\Opinion\Repository\FeedbackRepository;

/**
 * Sets the processing status of one feedback from a ticket system: POST {"uid": 123, "status": "Done"}.
 * Secret, record and access times are checked by EXT:reactions before this runs.
 */
final readonly class SetFeedbackStatusReaction implements ReactionInterface
{
    public function __construct(
        private ConfigurationProviderInterface $configurationProvider,
        private FeedbackRepository $feedbackRepository,
        #[Channel('opinion')]
        private LoggerInterface $logger,
    ) {}

    public static function getType(): string
    {
        return 'opinion-feedback-status';
    }

    public static function getDescription(): string
    {
        return 'LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:reaction.setStatus';
    }

    public static function getIconIdentifier(): string
    {
        return 'opinion-feedback';
    }

    /**
     * @param array<mixed> $payload
     */
    public function react(ServerRequestInterface $request, array $payload, ReactionInstruction $reaction): ResponseInterface
    {
        $uid = $payload['uid'] ?? null;
        $uid = is_string($uid) && ctype_digit($uid) ? (int)$uid : $uid;
        $sentStatus = $payload['status'] ?? null;
        if (!is_int($uid) || $uid < 1 || !is_string($sentStatus)) {
            return $this->reject($reaction, 0, 400, 'The body needs a positive integer "uid" and a string "status".');
        }

        $statusValues = $this->configurationProvider->getConfiguration()->statusValues();
        $map = self::parseStatusMap((string)($reaction->toArray()['tx_opinion_status_map'] ?? ''), $statusValues);
        $sentStatus = trim($sentStatus);
        $status = $map[mb_strtolower($sentStatus)] ?? (in_array($sentStatus, $statusValues, true) ? $sentStatus : null);
        if ($status === null) {
            return $this->reject($reaction, $uid, 422, 'The status is neither mapped nor configured.');
        }

        $record = $this->feedbackRepository->findByUid($uid);
        if ($record === null) {
            return $this->reject($reaction, $uid, 404, 'No feedback with this uid.');
        }

        $oldStatus = (string)$record['status'];
        if ($oldStatus !== $status) {
            $this->feedbackRepository->updateStatus($uid, $status);
            $this->logger->info('Reaction "{reaction}" set the status of feedback {uid} from {old} to {new}', [
                'reaction' => $reaction->getName(),
                'uid' => $uid,
                'old' => $oldStatus,
                'new' => $status,
            ]);
        }

        return new JsonResponse(['success' => true, 'uid' => $uid, 'status' => $status]);
    }

    /**
     * Lines "External name=status"; names lower-cased, entries without name or with a target that is not configured dropped.
     *
     * @param list<string> $statusValues
     * @return array<string, string> external name => status
     */
    public static function parseStatusMap(string $statusMap, array $statusValues): array
    {
        $map = [];
        foreach (GeneralUtility::trimExplode("\n", $statusMap, true) as $line) {
            $separator = strrpos($line, '=');
            if ($separator === false) {
                continue;
            }
            $name = mb_strtolower(trim(substr($line, 0, $separator)));
            $status = trim(substr($line, $separator + 1));
            if ($name !== '' && in_array($status, $statusValues, true)) {
                $map[$name] = $status;
            }
        }

        return $map;
    }

    private function reject(ReactionInstruction $reaction, int $uid, int $statusCode, string $error): ResponseInterface
    {
        $this->logger->warning('Reaction "{reaction}" rejected a status change for feedback {uid}: {error}', [
            'reaction' => $reaction->getName(),
            'uid' => $uid,
            'error' => $error,
        ]);

        return new JsonResponse(['success' => false, 'error' => $error], $statusCode);
    }
}
