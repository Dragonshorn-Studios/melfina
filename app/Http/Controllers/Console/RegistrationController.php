<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Models\AgentPlatform;
use App\Models\AgentRegistration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Owner decision over a self-registration request: accept creates the
 * agent with the submitted name, description, and persona; reject
 * creates nothing. Platform is a registrant suggestion — the owner
 * keeps or changes it on accept, and that final choice is copied to
 * the agent. Other untrusted fields are not edited here.
 */
class RegistrationController extends Controller
{
    public function accept(Request $request, AgentRegistration $registration): RedirectResponse
    {
        $this->authorize('update', $registration);

        $validated = $request->validate([
            'platform' => ['nullable', 'string', Rule::in(AgentPlatform::values())],
        ]);

        $platform = $request->exists('platform')
            ? ($validated['platform'] ?? null)
            : $registration->platform;

        try {
            $registration->accept($platform);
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
        $this->authorize('update', $registration);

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
