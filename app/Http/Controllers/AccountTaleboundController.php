<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Services\TaleboundAccountService;
use App\Http\Controllers\Concerns\ResolvesBnetUser;
use Illuminate\Http\JsonResponse;

/**
 * L'API de la vue « Talebound » du compte : ce que le compte possède des récompenses du mode.
 */
class AccountTaleboundController extends Controller
{
    use ResolvesBnetUser;

    public function __construct(
        private readonly TaleboundAccountService $taleboundAccountService,
    ) {}

    public function show(): JsonResponse
    {
        $result = $this->taleboundAccountService->get();

        return $result['status'] === 'unauthenticated'
            ? response()->json(['error' => 'Not authenticated'], 401)
            : response()->json($result);
    }

    public function refresh(): JsonResponse
    {
        if ($this->getAuthenticatedUserId() === null) {
            return response()->json(['error' => 'Not authenticated'], 401);
        }

        $this->taleboundAccountService->refresh();

        return response()->json(['success' => true]);
    }
}
