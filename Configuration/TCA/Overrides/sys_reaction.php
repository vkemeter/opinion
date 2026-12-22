<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Schema\Struct\SelectItem;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use Vkemeter\Opinion\Reaction\SetFeedbackStatusReaction;

// EXT:reactions is optional
if (!isset($GLOBALS['TCA']['sys_reaction'])) {
    return;
}

ExtensionManagementUtility::addTCAcolumns('sys_reaction', [
    'tx_opinion_status_map' => [
        'label' => 'LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:reaction.statusMap',
        'description' => 'LLL:EXT:opinion/Resources/Private/Language/locallang.xlf:reaction.statusMap.description',
        'config' => [
            'type' => 'text',
            'rows' => 5,
            'cols' => 40,
            'placeholder' => "Done=closed\nIn Progress=in_progress",
        ],
    ],
]);

ExtensionManagementUtility::addTcaSelectItem('sys_reaction', 'reaction_type', new SelectItem(
    type: 'select',
    label: SetFeedbackStatusReaction::getDescription(),
    value: SetFeedbackStatusReaction::getType(),
    icon: SetFeedbackStatusReaction::getIconIdentifier(),
));

$GLOBALS['TCA']['sys_reaction']['types'][SetFeedbackStatusReaction::getType()] = [
    'showitem' => '
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
            --palette--;;config,
            tx_opinion_status_map,
        --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
            --palette--;;access',
];
