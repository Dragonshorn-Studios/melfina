<?php

namespace App\Models;

use App\Support\AgentName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Runtime report-in via POST /api/enroll (`melfe_` key + `remote_id`).
 * Distinct from AgentRegistration, which is an unregistered MCP fleet
 * caller asking the owner to create an agent before any key is minted.
 * `remote_id` de-dupes repeat reports; `scopes` freezes the allowlist
 * the owner chose at accept time so every later mint is deterministic.
 *
 * @property int $id
 * @property string $remote_id
 * @property string $name
 * @property string $status
 * @property int|null $agent_id
 * @property list<string>|null $scopes
 */
#[Fillable(['remote_id', 'name', 'status', 'agent_id', 'scopes'])]
class AgentEnrollment extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REVOKED = 'revoked';

    protected function casts(): array
    {
        return ['scopes' => 'array'];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return HasMany<AgentApiKey, $this>
     */
    public function mintedKeys(): HasMany
    {
        return $this->hasMany(AgentApiKey::class, 'enrollment_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isRevoked(): bool
    {
        return $this->status === self::STATUS_REVOKED;
    }

    /**
     * Whether the claimed name already belongs to an agent — the console
     * flags it so the owner knows accepting binds to an existing brain.
     */
    public function claimedAgentExists(): bool
    {
        try {
            $claim = AgentName::claim($this->name);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $claim !== '' && Agent::query()->where('name_key', $claim)->exists();
    }

    /**
     * Accept the report-in: bind to an existing agent with the same name,
     * or create one (no `melf_` key — minted credentials only). Runs in a
     * transaction with the caller's agent resolution.
     *
     * @param  list<string>  $scopes
     */
    public function accept(Agent $agent, array $scopes): void
    {
        $this->forceFill([
            'status' => self::STATUS_ACCEPTED,
            'agent_id' => $agent->id,
            'scopes' => $scopes,
        ])->save();
    }

    /**
     * Revoke acceptance (or decline a pending report): flips the status
     * and revokes every live key minted from this enrollment.
     */
    public function revoke(): void
    {
        $this->status = self::STATUS_REVOKED;
        $this->save();

        $this->mintedKeys()->whereNull('revoked_at')->get()
            ->each(fn (AgentApiKey $key) => $key->revoke());
    }
}
