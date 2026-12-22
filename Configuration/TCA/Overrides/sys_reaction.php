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
        'label' => 'opinion.messages:reaction.statusMap',
        'description' => 'opinion.messages:reaction.statusMap.description',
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
        --div--;core.form.tabs:general,
            --palette--;;config,
            tx_opinion_status_map,
        --div--;core.form.tabs:access,
            --palette--;;access',
];
