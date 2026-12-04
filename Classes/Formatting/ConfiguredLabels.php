<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Formatting;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Localization\Locales;
use Vkemeter\Opinion\Configuration\OpinionConfiguration;

/**
 * Label of a value of a configured list (categories, statuses): the translation
 * LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:<list>.<value>, otherwise the configured label, otherwise the value.
 */
final readonly class ConfiguredLabels
{
    public function __construct(
        private LanguageServiceFactory $languageServiceFactory,
        private Locales $locales,
    ) {}

    /**
     * The label in the language f:translate would use for this request (default language without one).
     */
    public function labelForRequest(string $list, string $value, OpinionConfiguration $configuration, ?ServerRequestInterface $request): string
    {
        return $this->label($list, $value, $configuration, $this->languageServiceFactory->create($request !== null ? $this->locales->createLocaleFromRequest($request) : 'default'));
    }

    public function label(string $list, string $value, OpinionConfiguration $configuration, LanguageService $languageService): string
    {
        $configured = match ($list) {
            'category' => $configuration->categories,
            'status' => $configuration->statuses,
            default => throw new \InvalidArgumentException(sprintf('Unknown configured list "%s".', $list), 1795551289),
        };
        $translation = $languageService->sL('LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:' . $list . '.' . $value);
        if ($translation !== '') {
            return $translation;
        }

        return ($configured[$value] ?? '') !== '' ? $configured[$value] : $value;
    }
}
