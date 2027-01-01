<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

trait ReadsAddressParameters
{
    /**
     * A parameter given as a list is ignored, as if the address did not hold it.
     */
    private function parameter(Request $request, string $name): ?string
    {
        $value = $request->query($name);

        return is_string($value) ? $value : null;
    }
}
