<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Player\CurrentPlayer;
use App\Application\Player\ErasureConfirmation;
use App\Application\Player\PlayerDataEraser;
use App\Http\Auth\RememberedLoginCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AccountDataController extends Controller
{
    public function __construct(
        private readonly CurrentPlayer $currentPlayer,
        private readonly PlayerDataEraser $playerDataEraser,
    ) {}

    public function destroy(Request $request): JsonResponse|Response
    {
        $bnetUserId = $this->currentPlayer->id();

        if ($bnetUserId === null) {
            return response()->json(['error' => 'Not authenticated'], 401);
        }

        $request->validate(['confirmation' => ['required', 'string']]);

        if (! $this->expectedConfirmation()->matches($request->string('confirmation')->value())) {
            return response()->json(['error' => 'Confirmation does not match'], 422);
        }

        $this->playerDataEraser->erase($bnetUserId);
        $this->currentPlayer->close();
        $request->session()->flash('success', __('account.delete.done'));

        return response()->noContent()->withCookie(RememberedLoginCookie::forgotten());
    }

    private function expectedConfirmation(): ErasureConfirmation
    {
        return ErasureConfirmation::for($this->currentPlayer->battleTag(), __('account.delete.confirm_word'));
    }
}
