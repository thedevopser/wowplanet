<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\DTOs\CharacterProfileDTO;
use App\Application\Services\CharacterProfileLookup;
use App\Application\Services\CharacterSeoService;
use App\Application\Services\CrossCharacterService;
use App\Application\Services\UserCharacterService;
use App\Domain\Exceptions\BlizzardUnavailableException;
use App\Domain\Exceptions\CharacterNotFoundException;
use App\Domain\Exceptions\ImplausibleCharacterException;
use App\Domain\Services\CharacterNamingRules;
use App\Http\Character\CharacterSheetView;
use App\Http\Character\UnknownCharacterSheetSegment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class CharacterController extends Controller
{
    public function __construct(
        private readonly CharacterProfileLookup $characterProfileLookup,
        private readonly CrossCharacterService $crossCharacterService,
        private readonly UserCharacterService $userCharacterService,
        private readonly CharacterSeoService $characterSeoService,
        private readonly CharacterNamingRules $characterNamingRules,
    ) {}

    /**
     * Page personnage rendue via Inertia (SSR-compatible). Les segments facultatifs
     * désignent une section et un sous-onglet ; l'URL de base reste la seule canonique.
     */
    public function page(Request $request, string $realm, string $name, ?string $section = null, ?string $sub = null): InertiaResponse|Response
    {
        $segments = array_values(array_filter([$realm, $name, $section, $sub], is_string(...)));
        $lowercase = array_map(mb_strtolower(...), $segments);

        if ($segments !== $lowercase) {
            return redirect('/character/'.implode('/', $lowercase), 301);
        }

        try {
            $view = CharacterSheetView::fromSegments($section, $sub);
            $this->characterNamingRules->assertPlausible($realm, $name);
        } catch (UnknownCharacterSheetSegment|ImplausibleCharacterException) {
            return $this->renderNotFound($request, $realm, $name);
        }

        $isOwner = $this->isOwnedByViewer($realm, $name);

        try {
            // The owner reads Blizzard live to see a fresh loot at once; everyone else shares the cache.
            $profile = $isOwner
                ? $this->characterProfileLookup->refresh($realm, $name)
                : $this->characterProfileLookup->find($realm, $name);
        } catch (CharacterNotFoundException) {
            Log::info('Character not found on Blizzard', $this->lookupContext($request, $realm, $name));

            return $this->renderNotFound($request, $realm, $name);
        } catch (BlizzardUnavailableException $blizzardUnavailableException) {
            Log::warning('Blizzard API saturated', $this->lookupContext($request, $realm, $name));

            return $this->renderUnavailable($request, $realm, $name, $blizzardUnavailableException);
        } catch (\Exception $exception) {
            Log::error('Failed to render character page', [
                ...$this->lookupContext($request, $realm, $name),
                'exception' => $exception->getMessage(),
            ]);

            return $this->renderNotFound($request, $realm, $name);
        }

        $this->mergeIntoCrossCharacterData($profile, $isOwner);

        return Inertia::render('CharacterPage', [
            'character' => $profile,
            'realm' => $realm,
            'name' => $name,
            'section' => $view->section?->value,
            'sub' => $view->sub,
            'meta' => $this->characterSeoService->buildCharacterMeta($profile, $realm, $name),
            'isOwner' => $isOwner,
        ]);
    }

    public function show(Request $request, string $realm, string $name): JsonResponse
    {
        try {
            $this->characterNamingRules->assertPlausible($realm, $name);
        } catch (ImplausibleCharacterException) {
            return $this->characterNotFoundJson();
        }

        try {
            $isOwner = $this->isOwnedByViewer($realm, $name);
            $profile = $isOwner
                ? $this->characterProfileLookup->refresh($realm, $name)
                : $this->characterProfileLookup->find($realm, $name);
            $this->mergeIntoCrossCharacterData($profile, $isOwner);

            return response()->json($profile);
        } catch (CharacterNotFoundException) {
            Log::info('Character not found on Blizzard', $this->lookupContext($request, $realm, $name));

            return $this->characterNotFoundJson();
        } catch (BlizzardUnavailableException $blizzardUnavailableException) {
            Log::warning('Blizzard API saturated', $this->lookupContext($request, $realm, $name));

            return response()->json(
                ['error' => 'Blizzard API is temporarily unavailable'],
                Response::HTTP_SERVICE_UNAVAILABLE,
                ['Retry-After' => (string) $blizzardUnavailableException->retryAfterSeconds()],
            );
        } catch (\Exception $exception) {
            Log::error('Failed to fetch character profile', [
                ...$this->lookupContext($request, $realm, $name),
                'exception' => $exception->getMessage(),
            ]);

            return $this->characterNotFoundJson();
        }
    }

    /**
     * The address and user agent tell a crawler from a reader when the quota is drained.
     *
     * @return array{realm: string, name: string, ip: string|null, user_agent: string|null}
     */
    private function lookupContext(Request $request, string $realm, string $name): array
    {
        return ['realm' => $realm, 'name' => $name, 'ip' => $request->ip(), 'user_agent' => $request->userAgent()];
    }

    private function characterNotFoundJson(): JsonResponse
    {
        return response()->json([
            'error' => 'Character not found or Blizzard API error',
        ], 404);
    }

    private function isOwnedByViewer(string $realm, string $name): bool
    {
        return $this->userCharacterService->isAuthenticated()
            && $this->userCharacterService->ownsCharacter($realm, $name);
    }

    /**
     * Only a character of the account may feed its cross-character data: merging
     * another player's sheet would credit the account with progress it never made.
     */
    private function mergeIntoCrossCharacterData(CharacterProfileDTO $characterProfileDTO, bool $isOwner): void
    {
        if (! $isOwner) {
            return;
        }

        try {
            $this->crossCharacterService->mergeCurrentCharacter($characterProfileDTO);
        } catch (\Exception $exception) {
            Log::debug('Cross-character piggyback failed', ['exception' => $exception->getMessage()]);
        }
    }

    private function renderNotFound(Request $request, string $realm, string $name): Response
    {
        return $this->renderEmptySheet($request, $realm, $name, unavailable: false)->setStatusCode(Response::HTTP_NOT_FOUND);
    }

    private function renderUnavailable(Request $request, string $realm, string $name, BlizzardUnavailableException $blizzardUnavailableException): Response
    {
        $response = $this->renderEmptySheet($request, $realm, $name, unavailable: true)->setStatusCode(Response::HTTP_SERVICE_UNAVAILABLE);
        $response->headers->set('Retry-After', (string) $blizzardUnavailableException->retryAfterSeconds());

        return $response;
    }

    private function renderEmptySheet(Request $request, string $realm, string $name, bool $unavailable): Response
    {
        return Inertia::render('CharacterPage', [
            'character' => null,
            'realm' => $realm,
            'name' => $name,
            'section' => null,
            'sub' => null,
            'meta' => $this->characterSeoService->buildNotFoundCharacterMeta($realm, $name),
            'isOwner' => false,
            'unavailable' => $unavailable,
        ])->toResponse($request);
    }
}
