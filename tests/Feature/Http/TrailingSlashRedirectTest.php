<?php

declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

function siteRootUrl(): string
{
    return rtrim((string) config('app.url'), '/');
}

// The test client strips trailing slashes from the URI it is given, so the request is sent to the kernel as is.
function getWithTrailingSlash(string $uri): TestResponse
{
    return TestResponse::fromBaseResponse(resolve(Kernel::class)->handle(Request::create(siteRootUrl().$uri)));
}

test('a public page with a trailing slash redirects permanently, query string kept', function (string $uri, string $target): void {
    getWithTrailingSlash($uri)->assertMovedPermanently()->assertRedirect(siteRootUrl().$target);
})->with([
    'faq' => ['/faq/', '/faq'],
    'english home' => ['/en/', '/en'],
    'query string' => ['/faq/?utm_source=forum', '/faq?utm_source=forum'],
]);

test('the root is served without redirection', function (): void {
    getWithTrailingSlash('/')->assertOk();
});

test('api and docs urls are left to their own routing', function (string $uri): void {
    getWithTrailingSlash($uri)->assertNotFound();
})->with(['/api/', '/api/unknown/', '/docs/']);

test('behind the proxy the redirection keeps the https scheme of the visitor', function (): void {
    $request = Request::create('http://wowplanet.fr/faq/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

    TestResponse::fromBaseResponse(resolve(Kernel::class)->handle($request))->assertMovedPermanently()
        ->assertRedirect('https://wowplanet.fr/faq');
});
