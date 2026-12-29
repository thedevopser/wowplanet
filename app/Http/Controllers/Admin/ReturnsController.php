<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Returns\ReturnsReport;
use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ReturnsController extends Controller
{
    public function __construct(
        private readonly ReturnsReport $returnsReport,
    ) {}

    public function page(): InertiaResponse
    {
        try {
            $returns = $this->returnsReport->measure();
        } catch (QueryException $queryException) {
            Log::error('Player returns could not be computed', ['exception' => $queryException]);
            $returns = ['state' => 'unavailable'];
        }

        return Inertia::render('AdminReturnsPage', ['returns' => $returns]);
    }
}
