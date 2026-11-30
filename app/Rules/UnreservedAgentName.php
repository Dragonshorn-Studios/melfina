<?php

namespace App\Rules;

use App\Mcp\PluginRepo;
use App\Support\AgentName;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Translation\PotentiallyTranslatedString;
use InvalidArgumentException;

/**
 * Reject agent names that are unsafe (control, zero-width, non-ASCII
 * lookalikes) or that collide with a reserved value: the public fleet
 * package's derived repo name, and `owner` — the magic author stamp the
 * knowledge graph writes for the operator's own edits.
 */
class UnreservedAgentName implements ValidationRule
{
    public function __construct(private readonly ?string $existingName = null) {}

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            // Description-only edits re-post the stored name. Skip the
            // character whitelist when the fold matches so a legacy name
            // (spaces, diacritics the old ASCII rule rejected) can still
            // be saved. Uniqueness stays on name_key.
            if ($this->existingName !== null
                && AgentName::fold((string) $value) === AgentName::fold($this->existingName)) {
                return;
            }

            $display = AgentName::display((string) $value);
        } catch (InvalidArgumentException $e) {
            $fail($e->getMessage());

            return;
        }

        if (Str::slug($display).'.git' === app(PluginRepo::class)->publicRepoName()) {
            $fail('This name is reserved by the fleet plugin repo.');
        }

        if (AgentName::claim($display) === 'owner') {
            $fail('This name is reserved for the operator.');
        }
    }
}
