<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Adminpanel;

use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use TYPO3\CMS\Adminpanel\ModuleApi\ContentProviderInterface;
use TYPO3\CMS\Adminpanel\ModuleApi\DataProviderInterface;
use TYPO3\CMS\Adminpanel\ModuleApi\ModuleData;
use TYPO3\CMS\Adminpanel\ModuleApi\ModuleInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Routing\PageArguments;
use Vkemeter\Opinion\Configuration\ConfigurationProviderInterface;
use Vkemeter\Opinion\Domain\Source;
use Vkemeter\Opinion\Formatting\ConfiguredLabels;
use Vkemeter\Opinion\Repository\FeedbackRepository;

/**
 * List of the open frontend feedback of the current page: text, date and status only, no sender.
 * Administrators get a link from each entry to its detail view in the module "Feedback".
 */
#[Autoconfigure(public: true)]
final readonly class PageFeedbackSubModule implements ModuleInterface, DataProviderInterface, ContentProviderInterface
{
    public const int LIMIT = 10;

    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private FeedbackRepository $feedbackRepository,
        private UriBuilder $uriBuilder,
        private ConfiguredLabels $configuredLabels,
        private ConfigurationProviderInterface $configurationProvider,
    ) {}

    public function getIdentifier(): string
    {
        return 'opinion_page_list';
    }

    public function getLabel(): string
    {
        return $this->languageServiceFactory->createFromUserPreferences($this->getBackendUser())->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:adminpanel.pageFeedback.label');
    }

    public function getDataToStore(ServerRequestInterface $request): ModuleData
    {
        $routing = $request->getAttribute('routing');
        $pageUid = $routing instanceof PageArguments ? $routing->getPageId() : 0;

        return new ModuleData([
            'items' => $pageUid > 0 ? $this->feedbackRepository->findOpenByPage($pageUid, Source::Frontend, self::LIMIT) : [],
            'total' => $pageUid > 0 ? $this->feedbackRepository->countOpenByPage($pageUid, Source::Frontend) : 0,
        ]);
    }

    public function getContent(ModuleData $data): string
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences($this->getBackendUser());
        $items = is_array($data['items'] ?? null) ? $data['items'] : [];
        if ($items === []) {
            // Read by adminpanel-module.js, which removes the entry from the bar
            return '<div data-opinion-no-page-feedback hidden></div>';
        }
        $isAdmin = $this->getBackendUser()?->isAdmin() ?? false;
        $configuration = $this->configurationProvider->getConfiguration();
        $rows = '';
        foreach ($items as $item) {
            $message = nl2br(htmlspecialchars((string)$item['message']));
            if ($isAdmin) {
                // Shareable URL without token: opened in a new tab, the backend loads with the detail view
                $message = sprintf(
                    '<a href="%s" target="_blank" rel="noopener" title="%s">%s</a>',
                    htmlspecialchars((string)$this->uriBuilder->buildUriFromRoute('opinion_feedback.show', ['uid' => (int)$item['uid']], UriBuilder::SHAREABLE_URL)),
                    htmlspecialchars($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:pageFeedback.show')),
                    $message,
                );
            }
            $rows .= sprintf(
                '<tr><td class="typo3-adminPanel-table-cell-key">%s</td><td>%s</td><td>%s</td></tr>',
                htmlspecialchars(date('d.m.Y H:i', (int)$item['crdate'])),
                $message,
                htmlspecialchars($this->configuredLabels->label('status', (string)$item['status'], $configuration, $languageService)),
            );
        }
        $more = (int)($data['total'] ?? 0) - count($items);

        return sprintf(
            '<p>%s</p><div class="typo3-adminPanel-table-overflow"><table class="typo3-adminPanel-table"><thead><tr><th>%s</th><th>%s</th><th>%s</th></tr></thead><tbody>%s</tbody></table></div>%s',
            htmlspecialchars($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:adminpanel.pageFeedback.description')),
            htmlspecialchars($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:module.list.date')),
            htmlspecialchars($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:tx_opinion_feedback.message')),
            htmlspecialchars($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:tx_opinion_feedback.status')),
            $rows,
            $more > 0 ? '<p>' . htmlspecialchars(sprintf($languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:pageFeedback.more'), $more)) . '</p>' : '',
        );
    }

    private function getBackendUser(): ?BackendUserAuthentication
    {
        $backendUser = $GLOBALS['BE_USER'] ?? null;

        return $backendUser instanceof BackendUserAuthentication ? $backendUser : null;
    }
}
