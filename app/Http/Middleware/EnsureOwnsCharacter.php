<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Player\CharacterSheetGate;
use App\Application\Player\SheetAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the endpoints of a character sheet, whose routes name the character by `realm` and `name`.
 */
final readonly class EnsureOwnsCharacter
{
    public function __construct(private CharacterSheetGate $characterSheetGate) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $access = $this->characterSheetGate->accessTo(
            (string) $request->route('realm'),
            (string) $request->route('name'),
        );

        return match ($access) {
            SheetAccess::Granted => $next($request),
            SheetAccess::Anonymous => response()->json(['error' => 'Not authenticated'], Response::HTTP_UNAUTHORIZED),
            SheetAccess::Refused => response()->json(['error' => 'Character not on this account'], Response::HTTP_FORBIDDEN),
        };
    }
}
