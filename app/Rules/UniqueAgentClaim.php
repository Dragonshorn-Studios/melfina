<?php

namespace App\Rules;

use App\Models\Agent;
use App\Support\AgentName;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use InvalidArgumentException;

/**
 * Case-insensitive uniqueness on the folded agent name (name_key).
 */
class UniqueAgentClaim implements ValidationRule
{
    public function __construct(
        private readonly ?int $ignoreAgentId = null,
        private readonly ?string $existingName = null,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            if ($this->existingName !== null
                && AgentName::fold((string) $value) === AgentName::fold($this->existingName)) {
                return;
            }

            $claim = AgentName::claim((string) $value);
        } catch (InvalidArgumentException $e) {
            $fail($e->getMessage());

            return;
        }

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
