<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Mcp\ToolCatalog;
use App\Models\Agent;
use App\Models\AgentEnrollment;
use App\Rules\UnreservedAgentName;
use App\Support\AgentName;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The owner decision over a self-enrollment report: accept binds the
 * runtime's claimed name to an agent (found by name, or created) under a
 * chosen scope allowlist; revoke/decline kills future mints plus every
 * key already minted from the enrollment.
 */
class EnrollmentController extends Controller
{
    /**
     * Accept a pending report. The claimed name becomes (or attaches to)
     * an agent with no `melf_…` key of its own when created — enrollment
     * agents authenticate only through minted scoped keys.
     */
    public function accept(Request $request, AgentEnrollment $enrollment, ToolCatalog $catalog): RedirectResponse
    {
        if (! $enrollment->isPending()) {
            throw ValidationException::withMessages([
                'enrollment' => 'This enrollment was already decided.',
            ]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', new UnreservedAgentName],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in($catalog->scopeChoices())],
        ]);

        try {
            $display = AgentName::display($validated['name']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages([
                'name' => $e->getMessage(),
            ]);
        }

        $claim = AgentName::claim($display);

        DB::transaction(function () use ($enrollment, $validated, $display, $claim): void {
            // Bind only on an exact stored name. A case/lookalike variant
            // of an existing agent is a collision, not a silent attach.
            $exact = Agent::query()->where('name', $display)->first();
            $folded = Agent::query()->where('name_key', $claim)->first();

            if ($folded !== null && ($exact === null || $folded->id !== $exact->id)) {
                throw ValidationException::withMessages([
                    'name' => 'An agent with this name already exists.',
                ]);
            }

            $agent = $exact ?? Agent::query()->create(['name' => $display]);

            $enrollment->accept($agent, $validated['scopes']);
        });

        return redirect()
            ->route('console.agents.index')
            ->with('status', "Enrollment '{$enrollment->remote_id}' accepted.");
    }

    /**
     * Revoke acceptance, or decline a pending report — same endpoint;
     * accepting again isn't possible once decided.
     */
    public function revoke(AgentEnrollment $enrollment): RedirectResponse
    {
        DB::transaction(fn () => $enrollment->revoke());

        return redirect()
            ->route('console.agents.index')
            ->with('status', "Enrollment '{$enrollment->remote_id}' revoked.");
    }
}
