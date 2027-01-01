<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Application\Expansion\OriginQuery;
use App\Application\Expansion\OriginSearch;
use App\Http\Controllers\Concerns\ReadsAddressParameters;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpansionOriginsController extends Controller
{
    use ReadsAddressParameters;

    public function search(Request $request, OriginSearch $originSearch): JsonResponse
    {
        return response()->json($originSearch->read(OriginQuery::fromAddress(
            $this->parameter($request, 'search'),
            $this->parameter($request, 'type'),
            $this->parameter($request, 'page'),
        )));
    }
}
