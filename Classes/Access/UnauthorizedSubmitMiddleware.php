<?php

declare(strict_types=1);

namespace Vkemeter\Opinion\Access;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Backend\Routing\Route;

/**
 * TYPO3 13 redirects requests to the submit route without backend session or with an invalid
 * token to the login; TYPO3 14 answers them with 401, which the dialog shows as expired session.
 */
final readonly class UnauthorizedSubmitMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $route = $request->getAttribute('route');
        if (!$route instanceof Route || $route->getOption('_identifier') !== 'ajax_opinion_submit') {
            return $response;
        }
        if ($response->getStatusCode() < 300 || $response->getStatusCode() >= 400) {
            return $response;
        }

        return $response->withStatus(401)->withoutHeader('Location');
    }
}
