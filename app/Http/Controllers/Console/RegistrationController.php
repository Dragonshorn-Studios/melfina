<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\AgentRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Owner decision over a self-registration request: accept creates the
 * agent with the submitted name, description, and persona; reject
 * creates nothing. One click either way — the owner does not edit the
 * untrusted fields here (they can edit the agent afterwards).
 */
class RegistrationController extends Controller
{
    public function accept(AgentRegistration $registration): RedirectResponse
    {
        if (! $registration->isPending()) {
            throw ValidationException::withMessages([
                'registration' => 'This request was already decided.',
            ]);
        }

        try {
            $registration->accept();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'registration' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('console.agents.index')
            ->with('status', "Registration '{$registration->name}' accepted.");
    }

    public function reject(AgentRegistration $registration): RedirectResponse
    {
        try {
            $registration->reject();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'registration' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->route('console.agents.index')
            ->with('status', "Registration '{$registration->name}' rejected.");
    }
}
