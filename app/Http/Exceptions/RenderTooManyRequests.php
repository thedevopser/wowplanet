<?php

declare(strict_types=1);

namespace App\Http\Exceptions;

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page of the site that hits its rate limiter answers with a page of the site, not with the
 * bare framework error. A JSON client keeps the framework answer.
 */
final class RenderTooManyRequests
{
    public function __invoke(ThrottleRequestsException $throttleRequestsException, Request $request): ?Response
    {
        if ($request->expectsJson()) {
            return null;
        }

        $response = Inertia::render('TooManyRequestsPage')->toResponse($request);
        $response->setStatusCode(Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->add($throttleRequestsException->getHeaders());

        return $response;
    }
}
