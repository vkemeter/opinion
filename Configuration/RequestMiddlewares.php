<?php

declare(strict_types=1);

use Vkemeter\Opinion\Access\UnauthorizedSubmitMiddleware;

return [
    'backend' => [
        'vkemeter/opinion/unauthorized-submit' => [
            'target' => UnauthorizedSubmitMiddleware::class,
            'after' => [
                'typo3/cms-backend/backend-routing',
            ],
            'before' => [
                'typo3/cms-core/request-token-middleware',
                'typo3/cms-backend/authentication',
            ],
        ],
    ],
];
