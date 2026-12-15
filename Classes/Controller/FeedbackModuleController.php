<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Controller;

use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageService;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use Vkemeter\Opinion\Access\AccessChecker;
use Vkemeter\Opinion\Configuration\ConfigurationProviderInterface;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;
use Vkemeter\Opinion\Domain\DeliveryStatus;
use Vkemeter\Opinion\Domain\Severity;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Factory\StoredSubmissionFactory;
use Vkemeter\Opinion\Formatting\ConfiguredLabels;
use Vkemeter\Opinion\Formatting\DataFlattener;
use Vkemeter\Opinion\Link\LinkableHosts;
use Vkemeter\Opinion\Link\ReportedUrl;
use Vkemeter\Opinion\Redelivery\Redeliverer;
use Vkemeter\Opinion\Repository\ConversationRepository;
use Vkemeter\Opinion\Repository\FeedbackFilter;
use Vkemeter\Opinion\Repository\FeedbackRepository;
use Vkemeter\Opinion\Storage\ScreenshotStorage;
use Vkemeter\Opinion\Validation\SubmissionValidator;

/**
 * Module "Feedback": administrators see all submissions and manage delivery
 * and status, other users who may send feedback see their own submissions.
 */
#[AsController]
final readonly class FeedbackModuleController
{
    private const int ITEMS_PER_PAGE = 50;
    private const int MESSAGE_MAX_LENGTH = 5000;

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private FeedbackRepository $feedbackRepository,
        private FileRepository $fileRepository,
        private DataFlattener $dataFlattener,
        private UriBuilder $uriBuilder,
        private IconFactory $iconFactory,
        private Redeliverer $redeliverer,
        private ConfigurationProviderInterface $configurationProvider,
        private FlashMessageService $flashMessageService,
        private AccessChecker $accessChecker,
        private ScreenshotStorage $screenshotStorage,
        private ConversationRepository $conversationRepository,
        private LinkableHosts $linkableHosts,
        private ClockInterface $clock,
        private ConfiguredLabels $configuredLabels,
    ) {}

    public function listAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->hasModuleAccess()) {
            return $this->accessDenied();
        }
        $senderUid = $this->getSenderFilter();
        $configuration = $this->configurationProvider->getConfiguration();
        $filter = FeedbackFilter::fromQueryParameters($request->getQueryParams(), $configuration);
        $filterParameters = $filter->toQueryParameters();
        $total = $this->feedbackRepository->countAll($senderUid, $filter);
        $pages = max(1, (int)ceil($total / self::ITEMS_PER_PAGE));
        $currentPage = min($pages, max(1, (int)($request->getQueryParams()['page'] ?? 1)));

        $items = $this->feedbackRepository->findPage(self::ITEMS_PER_PAGE, ($currentPage - 1) * self::ITEMS_PER_PAGE, $senderUid, $filter);
        $conversationEnabled = $configuration->conversationEnabled;
        $unreadUids = $conversationEnabled ? $this->conversationRepository->findUnreadFeedbackUids($this->getUserUid(), $senderUid) : [];
        $messageCounts = $conversationEnabled ? $this->conversationRepository->countByFeedbackUids(array_map(static fn(array $item): int => (int)$item['uid'], $items)) : [];

        $view = $this->moduleTemplateFactory->create($request);
        $view->assignMultiple([
            'items' => array_map(
                fn(array $item): array => [
                    ...$item,
                    'message_count' => $messageCounts[(int)$item['uid']] ?? 0,
                    'unread' => in_array((int)$item['uid'], $unreadUids, true),
                    // The address at submission time, also for senders deleted since
                    'sender_email' => $this->getSenderEmail(StoredSubmissionFactory::decode($item['system_info'] ?? null)),
                    'show_url' => $this->buildUri('opinion_feedback.show', ['uid' => (int)$item['uid'], ...$filterParameters]),
                ],
                $items,
            ),
            'total' => $total,
            'conversationEnabled' => $conversationEnabled,
            'isAdmin' => $this->isAdmin(),
            'filter' => $filterParameters,
            'filterActive' => $filter->isActive(),
            'filterForm' => $this->buildGetForm('opinion_feedback'),
            'filterOptions' => [
                'status' => $configuration->statusValues(),
                'category' => $configuration->categoryValues(),
                'severity' => array_map(static fn(Severity $case): string => $case->value, Severity::cases()),
                'source' => array_map(static fn(Source $case): string => $case->value, Source::cases()),
                'deliveryStatus' => array_map(static fn(DeliveryStatus $case): string => $case->value, DeliveryStatus::cases()),
            ],
            // Configured values have no fixed translation key
            'filterLabels' => [
                'category' => $this->labelsOf('category', $configuration->categoryValues(), $configuration),
                'status' => $this->labelsOf('status', $configuration->statusValues(), $configuration),
            ],
            'pagination' => [
                'current' => $currentPage,
                'pages' => $pages,
                'previous' => $currentPage > 1 ? $this->buildUri('opinion_feedback', ['page' => $currentPage - 1, ...$filterParameters]) : '',
                'next' => $currentPage < $pages ? $this->buildUri('opinion_feedback', ['page' => $currentPage + 1, ...$filterParameters]) : '',
            ],
        ]);

        return $view->renderResponse('FeedbackModule/List');
    }

    public function showAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->hasModuleAccess()) {
            return $this->accessDenied();
        }
        $uid = (int)($request->getQueryParams()['uid'] ?? 0);
        // Another user's feedback is treated like an unknown uid
        $record = $uid > 0 ? $this->feedbackRepository->findByUid($uid, $this->getSenderFilter()) : null;
        if ($record === null) {
            return new RedirectResponse($this->buildUri('opinion_feedback'));
        }

        $screenshots = $this->fileRepository->findByRelation(FeedbackRepository::TABLE, 'screenshot', $uid);
        $conversationEnabled = $this->configurationProvider->getConfiguration()->conversationEnabled;
        $messages = $conversationEnabled ? $this->conversationRepository->findByFeedback($uid) : [];
        if ($conversationEnabled) {
            // Only the viewer's own read state changes
            $this->conversationRepository->markRead($uid, $this->getUserUid());
        }
        $systemInfo = StoredSubmissionFactory::decode($record['system_info'] ?? null);
        $context = StoredSubmissionFactory::decode($record['context'] ?? null);
        $contextAtEnd = StoredSubmissionFactory::decode($record['context_at_end'] ?? null);
        $clientInfo = StoredSubmissionFactory::decode($record['client_info'] ?? null);

        $view = $this->moduleTemplateFactory->create($request);
        $filterParameters = FeedbackFilter::fromQueryParameters($request->getQueryParams(), $this->configurationProvider->getConfiguration())->toQueryParameters();
        $buttonBar = $view->getDocHeaderComponent()->getButtonBar();
        $buttonBar->addButton(
            $buttonBar->makeLinkButton()
                ->setHref($this->buildUri('opinion_feedback', $filterParameters))
                ->setTitle($this->getLanguageService()->sL('LLL:EXT:core/Resources/Private/Language/locallang_core.xlf:labels.goBack'))
                ->setIcon($this->iconFactory->getIcon('actions-view-go-back', IconSize::SMALL))
                ->setShowLabelText(true),
            ButtonBar::BUTTON_POSITION_LEFT,
        );
        $view->assignMultiple([
            'record' => $record,
            'sender' => is_array($systemInfo['backendUser'] ?? null) ? $systemInfo['backendUser'] : [],
            'screenshot' => $screenshots[0] ?? null,
            'pins' => SubmissionValidator::normalizePins(StoredSubmissionFactory::decode($record['pins'] ?? null)) ?? [],
            'video' => $this->fileRepository->findByRelation(FeedbackRepository::TABLE, 'video', $uid)[0] ?? null,
            'conversationEnabled' => $conversationEnabled,
            'messages' => $messages,
            'messageMaxLength' => self::MESSAGE_MAX_LENGTH,
            'isAdmin' => $this->isAdmin(),
            // Passed through the forms, so the way back to the list keeps the filter
            'filterParameters' => $filterParameters,
            'canRedeliver' => $this->isAdmin() && $this->redeliverer->isUndelivered($record),
            'deliveryChannels' => array_map(static fn(DeliveryStatus $status): string => $status->value, FeedbackRepository::deliveryChannelsOf($record) ?? []),
            // A status that is no longer configured stays selectable as the current one, so saving a message keeps it
            'statuses' => array_values(array_unique([...$this->configurationProvider->getConfiguration()->statusValues(), (string)$record['status']])),
            'reportedUrl' => ReportedUrl::fromDetails($clientInfo, $context, $this->linkableHosts->forRequest($request), true),
            // The URLs are shown once as reportedUrl
            'sections' => [
                'context' => $this->dataFlattener->flatten(array_diff_key($context, ['url' => true])),
                // Only where the recording ended elsewhere
                'contextAtEnd' => $contextAtEnd !== $context ? $this->dataFlattener->flatten($contextAtEnd) : [],
                'clientInfo' => $this->dataFlattener->flatten(array_diff_key($clientInfo, ['url' => true])),
                'systemInfo' => $this->dataFlattener->flatten(array_diff_key($systemInfo, ['backendUser' => true])),
            ],
        ]);

        return $view->renderResponse('FeedbackModule/Show');
    }

    /**
     * Saves the form of the detail view: a message (conversation) and, for administrators, the
     * status. Everything is validated first, then saved in one transaction or nothing is saved.
     */
    public function saveAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->hasModuleAccess()) {
            return $this->accessDenied();
        }
        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];
        $uid = (int)($body['uid'] ?? 0);
        // Another user's feedback is treated like an unknown uid
        $record = $uid > 0 ? $this->feedbackRepository->findByUid($uid, $this->getSenderFilter()) : null;
        if ($record === null) {
            return new RedirectResponse($this->buildUri('opinion_feedback'));
        }
        $redirect = new RedirectResponse($this->buildUri('opinion_feedback.show', ['uid' => $uid, ...$this->getPostedFilterParameters($body)]));

        // The form of administrators always sends the chosen status, the one of editors none
        $statusChosen = isset($body['status']);
        $status = null;
        if ($statusChosen) {
            $status = (string)$body['status'];
            $unchanged = $status === $record['status'];
            if (!$unchanged && !in_array($status, $this->configurationProvider->getConfiguration()->statusValues(), true)) {
                $this->addFlashMessage('module.status.invalid', 'module.save.title', ContextualFeedbackSeverity::ERROR);
                return $redirect;
            }
            if (!$unchanged && !$this->isAdmin()) {
                $this->addFlashMessage('module.status.denied', 'module.save.title', ContextualFeedbackSeverity::ERROR);
                return $redirect;
            }
            // Unchanged status: nothing to write
            $status = $unchanged ? null : $status;
        }

        $message = trim((string)($body['message'] ?? ''));
        if ($message !== '' && !$this->configurationProvider->getConfiguration()->conversationEnabled) {
            $this->addFlashMessage('module.conversation.disabled', 'module.save.title', ContextualFeedbackSeverity::ERROR);
            return $redirect;
        }
        if (mb_strlen($message) > self::MESSAGE_MAX_LENGTH) {
            $this->addFlashMessage('module.conversation.invalid', 'module.save.title', ContextualFeedbackSeverity::ERROR);
            return $redirect;
        }

        if ($message === '') {
            if ($status === null) {
                $this->addFlashMessage('module.save.nothing', 'module.save.title', ContextualFeedbackSeverity::INFO);
            } else {
                $this->feedbackRepository->updateStatus($uid, $status);
                $this->addFlashMessage('module.status.saved', 'module.save.title', ContextualFeedbackSeverity::OK);
            }
            return $redirect;
        }

        $userUid = $this->getUserUid();
        // A reply of the sender reopens closed feedback, unless a status was chosen in the same form
        $configuration = $this->configurationProvider->getConfiguration();
        $reopen = !$statusChosen && (int)$record['be_user'] === $userUid && $configuration->isClosed((string)$record['status']);
        $this->conversationRepository->add($uid, $userUid, $message, \DateTimeImmutable::createFromInterface($this->clock->now()), $reopen ? $configuration->reopenStatus : $status);
        $key = match (true) {
            $status !== null => 'module.save.saved',
            $reopen => 'module.conversation.reopened',
            default => 'module.conversation.saved',
        };
        $this->addFlashMessage($key, 'module.save.title', ContextualFeedbackSeverity::OK);

        return $redirect;
    }

    /**
     * Delivers the screenshot of one feedback; same access rules as the detail view.
     */
    public function screenshotAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->streamCapture($request, 'screenshot');
    }

    /**
     * Delivers the video of one feedback, with range requests for seeking; same access rules as the detail view.
     */
    public function videoAction(ServerRequestInterface $request): ResponseInterface
    {
        return $this->streamCapture($request, 'video');
    }

    /**
     * Delivers one feedback again, regardless of the attempt limit of opinion:redeliver.
     */
    public function redeliverAction(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->isAdmin()) {
            return $this->accessDenied();
        }
        $body = $request->getParsedBody();
        $uid = (int)(is_array($body) ? ($body['uid'] ?? 0) : 0);
        $record = $uid > 0 ? $this->feedbackRepository->findByUid($uid) : null;
        if ($record === null) {
            return new RedirectResponse($this->buildUri('opinion_feedback'));
        }

        $result = $this->redeliverer->isUndelivered($record)
            ? $this->redeliverer->redeliver($uid, $this->configurationProvider->getConfiguration())
            : null;
        [$key, $severity] = match ($result?->status) {
            DeliveryStatus::Sent => ['module.redeliver.sent', ContextualFeedbackSeverity::OK],
            DeliveryStatus::Failed, DeliveryStatus::Pending => ['module.redeliver.failed', ContextualFeedbackSeverity::ERROR],
            DeliveryStatus::Skipped => ['module.redeliver.skipped', ContextualFeedbackSeverity::WARNING],
            null => ['module.redeliver.impossible', ContextualFeedbackSeverity::WARNING],
        };
        $this->addFlashMessage($key, 'module.redeliver.title', $severity);

        return new RedirectResponse($this->buildUri('opinion_feedback.show', ['uid' => $uid, ...$this->getPostedFilterParameters($body)]));
    }

    /**
     * @return array<string, string>
     */
    private function getPostedFilterParameters(mixed $body): array
    {
        $filter = is_array($body) && is_array($body['filter'] ?? null) ? $body['filter'] : [];

        return FeedbackFilter::fromQueryParameters($filter, $this->configurationProvider->getConfiguration())->toQueryParameters();
    }

    /**
     * A GET form replaces the query of its action, so the route token goes into hidden fields.
     *
     * @return array{action: string, hidden: array<array-key, mixed>}
     */
    private function buildGetForm(string $route): array
    {
        $uri = $this->buildUri($route);
        parse_str((string)parse_url($uri, PHP_URL_QUERY), $hidden);

        return ['action' => (string)parse_url($uri, PHP_URL_PATH), 'hidden' => $hidden];
    }

    private function streamCapture(ServerRequestInterface $request, string $field): ResponseInterface
    {
        if (!$this->hasModuleAccess()) {
            return $this->accessDenied();
        }
        $uid = (int)($request->getQueryParams()['uid'] ?? 0);
        // Another user's feedback is treated like an unknown uid
        $record = $uid > 0 ? $this->feedbackRepository->findByUid($uid, $this->getSenderFilter()) : null;
        $file = $record !== null ? ($this->fileRepository->findByRelation(FeedbackRepository::TABLE, $field, $uid)[0] ?? null) : null;
        if (!$file instanceof FileReference) {
            return new HtmlResponse('', 404);
        }

        return $this->screenshotStorage->stream($file->getOriginalFile(), $request->getHeaderLine('Range'));
    }

    /**
     * Administrators always, also with the extension disabled; others only while they may send feedback.
     */
    private function hasModuleAccess(): bool
    {
        return $this->isAdmin() || $this->accessChecker->hasAccess($this->getBackendUser());
    }

    private function isAdmin(): bool
    {
        return $this->getBackendUser()?->isAdmin() ?? false;
    }

    /**
     * @return int|null uid of the current user for non-admins, null = all feedback
     */
    private function getSenderFilter(): ?int
    {
        return $this->isAdmin() ? null : $this->getUserUid();
    }

    private function accessDenied(): ResponseInterface
    {
        return new HtmlResponse($this->getLanguageService()->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:module.accessDenied'), 403);
    }

    private function getUserUid(): int
    {
        return (int)($this->getBackendUser()?->user['uid'] ?? 0);
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }

    /**
     * @param list<string> $values
     * @return array<string, string> value => label
     */
    private function labelsOf(string $list, array $values, OpinionConfiguration $configuration): array
    {
        $labels = [];
        foreach ($values as $value) {
            $labels[$value] = $this->configuredLabels->label($list, $value, $configuration, $this->getLanguageService());
        }

        return $labels;
    }

    private function addFlashMessage(string $key, string $titleKey, ContextualFeedbackSeverity $severity): void
    {
        $languageService = $this->getLanguageService();
        $this->flashMessageService->getMessageQueueByIdentifier()->enqueue(new FlashMessage(
            $languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:' . $key),
            $languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:' . $titleKey),
            $severity,
            true,
        ));
    }

    /**
     * @param array<string, int|string> $parameters
     */
    private function buildUri(string $route, array $parameters = []): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute($route, $parameters);
    }

    /**
     * @param array<string, mixed> $systemInfo
     */
    private function getSenderEmail(array $systemInfo): string
    {
        $sender = $systemInfo['backendUser'] ?? null;

        return is_array($sender) && is_string($sender['email'] ?? null) ? $sender['email'] : '';
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
