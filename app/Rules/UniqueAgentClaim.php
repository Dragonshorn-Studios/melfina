<?php

namespace App\Rules;

use App\Models\Agent;
use App\Support\AgentName;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Case-insensitive uniqueness on the folded agent name (name_key).
 */
class UniqueAgentClaim implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreAgentId = null) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $claim = AgentName::claim((string) $value);

        if ($claim === '') {
            return;
        }

        $query = Agent::query()->where('name_key', $claim);

        if ($this->ignoreAgentId !== null) {
            $query->whereKeyNot($this->ignoreAgentId);
        }

        if ($query->exists()) {
            $fail('An agent with this name already exists.');
        }
    }
}
