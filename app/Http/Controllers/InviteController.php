<?php

namespace App\Http\Controllers;

use App\Domain\Households\AcceptInvitation;
use App\Domain\Households\InvitationLookup;
use App\Domain\Pantry\ActiveHousehold;
use App\Exceptions\CodedHttpException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The page behind an invitation link: /invite/{token}.
 */
class InviteController extends Controller
{
    public function show(Request $request, string $token, InvitationLookup $lookup): View|Response|RedirectResponse
    {
        $invitation = $lookup->find($token);

        if ($invitation === null) {
            return response()->view('invite', ['state' => 'unknown'], 404);
        }

        if (! $lookup->isValid($invitation)) {
            return view('invite', ['state' => 'invalid']);
        }

        $user = $request->user();

        $details = [
            'token' => $token,
            'household' => $invitation->household->name,
            'inviter' => $invitation->creator?->name,
        ];

        if ($user === null) {
            // Kept for the registration or sign-in that follows.
            $request->session()->put('invitation_token', $token);

            return view('invite', ['state' => 'guest', ...$details]);
        }

        // Shown to a signed-in person: the confirmation below replaces what was kept.
        $request->session()->forget('invitation_token');

        return view('invite', [
            'state' => $invitation->household->members()->whereKey($user->getKey())->exists() ? 'member' : 'open',
            ...$details,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept, ActiveHousehold $activeHousehold): RedirectResponse
    {
        $request->session()->forget('invitation_token');

        try {
            $household = $accept($request->user(), $token);

            // So that / opens the household just joined.
            $activeHousehold->remember($request->user(), $household);
        } catch (CodedHttpException $e) {
            if ($e->errorCode !== 'already_member') {
                throw $e;
            }
        }

        return redirect()->route('dashboard');
    }
}
