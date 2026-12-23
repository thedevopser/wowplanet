<?php

declare(strict_types=1);

use App\Http\Middleware\RedirectTrailingSlash;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

function passThroughTrailingSlash(string $uri, string $method = 'GET'): Response
{
    return (new RedirectTrailingSlash)->handle(
        Request::create($uri, $method),
        fn (Request $request): Response => new Response('reached'),
    );
}

test('a page with a trailing slash moves permanently to its address without it', function (string $uri, string $target, string $method = 'GET'): void {
    $response = passThroughTrailingSlash($uri, $method);

    expect($response->getStatusCode())->toBe(Response::HTTP_MOVED_PERMANENTLY)
        ->and($response->headers->get('Location'))->toBe($target);
})->with([
    'french page' => ['https://wowplanet.fr/faq/', 'https://wowplanet.fr/faq'],
    'english home' => ['https://wowplanet.fr/en/', 'https://wowplanet.fr/en'],
    'nested page' => ['https://wowplanet.fr/base-de-donnees/montures/', 'https://wowplanet.fr/base-de-donnees/montures'],
    'several slashes' => ['https://wowplanet.fr/faq//', 'https://wowplanet.fr/faq'],
    'query string' => ['https://wowplanet.fr/classements-pvp/?page=2&search=thrall', 'https://wowplanet.fr/classements-pvp?page=2&search=thrall'],
    'head request' => ['https://wowplanet.fr/faq/', 'https://wowplanet.fr/faq', 'HEAD'],
]);

test('the redirection never leaves the site', function (): void {
    expect(passThroughTrailingSlash('https://wowplanet.fr//evil.example/')->headers->get('Location'))
        ->toBe('https://wowplanet.fr/evil.example');
});

test('a request that needs no redirection reaches the application', function (string $uri, string $method): void {
    expect(passThroughTrailingSlash($uri, $method)->getContent())->toBe('reached');
})->with([
    'root' => ['https://wowplanet.fr/', 'GET'],
    'page without slash' => ['https://wowplanet.fr/faq', 'GET'],
    'api' => ['https://wowplanet.fr/api/', 'GET'],
    'api endpoint' => ['https://wowplanet.fr/api/character/hyjal/thrall/', 'GET'],
    'docs' => ['https://wowplanet.fr/docs/', 'GET'],
    'docs page' => ['https://wowplanet.fr/docs/backend/', 'GET'],
    'form submission' => ['https://wowplanet.fr/faq/', 'POST'],
]);
