<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class RedirectTrailingSlash
{
    // @pest-mutate-ignore
    /** @var list<string> */
    private const array UNTOUCHED_FIRST_SEGMENTS = ['api', 'docs'];

    // @pest-mutate-ignore
    /** @var list<string> */
    private const array REDIRECTED_METHODS = [Request::METHOD_GET, Request::METHOD_HEAD];

    private const string SLASH = '/';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if (! $this->needsRedirect($request, $path)) {
            return $next($request);
        }

        return new RedirectResponse($this->targetUrl($request, $path), Response::HTTP_MOVED_PERMANENTLY);
    }

    private function needsRedirect(Request $request, string $path): bool
    {
        if (! in_array($request->getMethod(), self::REDIRECTED_METHODS, true)) {
            return false;
        }

        if ($path === self::SLASH || ! str_ends_with($path, self::SLASH)) {
            return false;
        }

        $firstSegment = explode(self::SLASH, trim($path, self::SLASH), 2)[0];

        return ! in_array($firstSegment, self::UNTOUCHED_FIRST_SEGMENTS, true);
    }

    private function targetUrl(Request $request, string $path): string
    {
        $target = $request->getSchemeAndHttpHost().$request->getBaseUrl().self::SLASH.trim($path, self::SLASH);
        $queryString = $request->getQueryString();

        return $queryString === null ? $target : $target.'?'.$queryString;
    }
}
