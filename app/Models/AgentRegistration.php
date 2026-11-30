<?php

namespace App\Models;

use App\Mcp\PluginRepo;
use App\Support\AgentName;
use Database\Factories\AgentRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Unregistered fleet-key MCP request to be added as an agent. Distinct from
 * AgentEnrollment, which is a runtime report-in over POST /api/enroll that
 * mints scoped keys after the owner accepts. Pending and rejected rows grant
 * no agent, no key, and no access; only accept creates an Agent.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $description
 * @property string|null $persona
 * @property string|null $platform
 * @property string $status
 * @property string|null $claim
 * @property int|null $agent_id
 */
#[Fillable(['uuid', 'name', 'description', 'persona', 'platform', 'status', 'claim', 'agent_id'])]
class AgentRegistration extends Model
{
    /** @use HasFactory<AgentRegistrationFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const NAME_MAX = 255;

    public const DESCRIPTION_MAX = 500;

    public const PERSONA_MAX = 20000;

    public const SUBMIT_LIMIT_PER_MINUTE = 5;

    public const SUBMIT_LIMIT_PER_HOUR = 10;

    public const SUBMIT_LIMIT_PER_DAY = 20;

    public const STATUS_LIMIT_PER_MINUTE = 30;

    public const PENDING_CAP = 100;

    public const REJECTED_RETENTION_DAYS = 7;

    public const INDEX_DECIDED_LIMIT = 20;

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAccepted(): bool
    {
        return $this->status === self::STATUS_ACCEPTED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Drop rejected rows older than the retention window so a key cannot
     * grow the table forever by cycling submit → reject.
     */
    public static function expireRejected(): int
    {
        return static::query()
            ->where('status', self::STATUS_REJECTED)
            ->where('updated_at', '<', now()->subDays(self::REJECTED_RETENTION_DAYS))
            ->delete();
    }

    /**
     * Store a pending request. Never creates an agent. The unique
     * `claim` (lowercase of the normalized name) plus agents.name_key
     * are the collision guards — an existing brain is never overwritten.
     *
     * @throws InvalidArgumentException
     */
    public static function submit(string $name, string $description, ?string $persona, ?string $platform = null): self
    {
        self::expireRejected();

        $display = AgentName::display($name);
        $claim = AgentName::claim($display);

        if (self::claimCollidesWithAgent($claim)) {
            throw new InvalidArgumentException('An agent with this name already exists.');
        }

        if (static::query()->where('claim', $claim)->exists()) {
            throw new InvalidArgumentException('A registration request for this name is already pending.');
        }

        if (self::claimCollidesWithPendingEnrollment($claim)) {
            throw new InvalidArgumentException('A pending enrollment already uses this name.');
        }

        if (static::query()->where('status', self::STATUS_PENDING)->count() >= self::PENDING_CAP) {
            throw new InvalidArgumentException('Too many pending registration requests.');
        }

        try {
            return static::query()->create([
                'uuid' => (string) Str::uuid(),
                'name' => $display,
                'description' => $description,
                'persona' => $persona,
                'platform' => $platform,
                'status' => self::STATUS_PENDING,
                'claim' => $claim,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('A registration request for this name is already pending.');
        }
    }

    /**
     * Create the agent from this pending row. Name, description, and
     * persona are copied as-is (untrusted input the owner already
     * reviewed). Platform is the owner's final choice, not the
     * registrant suggestion. No existing agent is updated.
     *
     * @throws InvalidArgumentException
     */
    public function accept(?string $platform = null): Agent
    {
        $agent = DB::transaction(function () use ($platform): Agent {
            $locked = static::query()
                ->whereKey($this->id)
                ->where('status', self::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new InvalidArgumentException('This request was already decided.');
            }

            $claim = AgentName::claim($locked->name);

            if (self::claimCollidesWithAgent($claim)) {
                throw new InvalidArgumentException('An agent with this name already exists.');
            }

            if (self::claimCollidesWithPendingEnrollment($claim)) {
                throw new InvalidArgumentException('A pending enrollment already uses this name.');
            }

            $display = AgentName::display($locked->name);

            try {
                $agent = Agent::query()->create([
                    'name' => $display,
                    'status' => Agent::STATUS_ACTIVE,
                    'description' => $locked->description,
                    'persona' => $locked->persona,
                    'platform' => $platform,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw new InvalidArgumentException('An agent with this name already exists.');
            }

            $updated = static::query()
                ->whereKey($this->id)
                ->where('status', self::STATUS_PENDING)
                ->update([
                    'status' => self::STATUS_ACCEPTED,
                    'agent_id' => $agent->id,
                    'claim' => null,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                throw new InvalidArgumentException('This request was already decided.');
            }

            return $agent;
        });

        $this->refresh();

        try {
            app(PluginRepo::class)->syncForAgent($agent);
        } catch (\Throwable $e) {
            Log::warning('plugin package sync failed', ['agent_id' => $agent->id, 'error' => $e->getMessage()]);
        }

        return $agent;
    }

    /**
     * Decline a pending request. Creates nothing; the claimed name
     * becomes free for a later request.
     *
     * @throws InvalidArgumentException
     */
    public function reject(): void
    {
        DB::transaction(function (): void {
            $locked = static::query()
                ->whereKey($this->id)
                ->where('status', self::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new InvalidArgumentException('This request was already decided.');
            }

            $updated = static::query()
                ->whereKey($this->id)
                ->where('status', self::STATUS_PENDING)
                ->update([
                    'status' => self::STATUS_REJECTED,
                    'claim' => null,
                    'updated_at' => now(),
                ]);

            if ($updated === 0) {
                throw new InvalidArgumentException('This request was already decided.');
            }
        });

        $this->refresh();
    }

    public static function claimCollidesWithAgent(string $claim): bool
    {
        return Agent::query()->where('name_key', $claim)->exists();
    }

    public static function claimCollidesWithPendingEnrollment(string $claim): bool
    {
        return AgentEnrollment::query()
            ->where('status', AgentEnrollment::STATUS_PENDING)
            ->get(['name'])
            ->contains(function (AgentEnrollment $enrollment) use ($claim): bool {
                try {
                    return AgentName::claim($enrollment->name) === $claim;
                } catch (InvalidArgumentException) {
                    return false;
                }
            });
    }
}
