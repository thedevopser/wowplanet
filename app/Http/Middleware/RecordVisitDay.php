<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Application\Player\CurrentPlayer;
use App\Application\Player\VisitDayRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Belongs to the web group only: an API call is not a visit.
 */
final readonly class RecordVisitDay
{
    public function __construct(
        private VisitDayRecorder $visitDayRecorder,
        private CurrentPlayer $currentPlayer,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod(Request::METHOD_GET)) {
            $this->visitDayRecorder->record($this->currentPlayer);
        }

        return $next($request);
    }
}
