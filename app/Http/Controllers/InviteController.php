<?php

namespace App\Http\Controllers;

use App\Domain\Households\AcceptInvitation;
use App\Domain\Households\InvitationLookup;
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

        if ($user === null) {
            // Kept for the registration or sign-in that follows.
            $request->session()->put('invitation_token', $token);

            return redirect()->route('register');
        }

        return view('invite', [
            'state' => $invitation->household->members()->whereKey($user->getKey())->exists() ? 'member' : 'open',
            'token' => $token,
            'household' => $invitation->household->name,
            'inviter' => $invitation->creator?->name,
        ]);
    }

    public function accept(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        try {
            $accept($request->user(), $token);
        } catch (CodedHttpException $e) {
            if ($e->errorCode !== 'already_member') {
                throw $e;
            }
        }

        return redirect()->route('dashboard');
    }
}
