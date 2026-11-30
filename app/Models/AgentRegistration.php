<?php

namespace App\Models;

use App\Mcp\PluginRepo;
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
 * One self-registration request from an unregistered agent. Pending and
 * rejected rows grant no agent, no key, and no access to mailboxes,
 * spaces, or any other agent data. Only accept creates an Agent, with
 * the submitted name, description, and persona.
 *
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $description
 * @property string|null $persona
 * @property string $status
 * @property string|null $claim
 * @property int|null $agent_id
 */
#[Fillable(['uuid', 'name', 'description', 'persona', 'status', 'claim', 'agent_id'])]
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

    public const STATUS_LIMIT_PER_MINUTE = 30;

    public const PENDING_CAP = 100;

    /**
     * MCP / HTTP tools an unregistered fleet caller may invoke without a
     * resolved agent. Anything else still needs a persona.
     *
     * @var list<string>
     */
    public const OPEN_TOOLS = [
        'request_registration',
        'get_registration_status',
    ];

    public static function isOpenTool(string $name): bool
    {
        return in_array($name, self::OPEN_TOOLS, true);
    }

    /**
     * Rate-limit bucket for the current caller. The fleet (or agent)
     * credential is hashed so plaintext never sits in the limiter key.
     */
    public static function callerRateKey(string $kind = 'submit'): string
    {
        $request = request();
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            $password = $request->getPassword();
            $token = is_string($password) ? $password : '';
        }

        return 'mcp-registration-'.$kind.':'.hash('sha256', $token);
    }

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
     * Store a pending request. Never creates an agent. The unique
     * `claim` column plus the agents.name unique index are the
     * collision guards — an existing brain is never overwritten.
     *
     * @throws InvalidArgumentException
     */
    public static function submit(string $name, string $description, ?string $persona): self
    {
        if (Agent::query()->where('name', $name)->exists()) {
            throw new InvalidArgumentException('An agent with this name already exists.');
        }

        if (static::query()->where('claim', $name)->exists()) {
            throw new InvalidArgumentException('A registration request for this name is already pending.');
        }

        if (static::query()->where('status', self::STATUS_PENDING)->count() >= self::PENDING_CAP) {
            throw new InvalidArgumentException('Too many pending registration requests.');
        }

        try {
            return static::query()->create([
                'uuid' => (string) Str::uuid(),
                'name' => $name,
                'description' => $description,
                'persona' => $persona,
                'status' => self::STATUS_PENDING,
                'claim' => $name,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new InvalidArgumentException('A registration request for this name is already pending.');
        }
    }

    /**
     * Create the agent from this pending row. The submitted fields are
     * copied as-is (untrusted input the owner already reviewed); no
     * existing agent is updated.
     *
     * @throws InvalidArgumentException
     */
    public function accept(): Agent
    {
        $agent = DB::transaction(function (): Agent {
            /** @var self $locked */
            $locked = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw new InvalidArgumentException('This request was already decided.');
            }

            if (Agent::query()->where('name', $locked->name)->exists()) {
                throw new InvalidArgumentException('An agent with this name already exists.');
            }

            $agent = Agent::query()->create([
                'name' => $locked->name,
                'status' => Agent::STATUS_ACTIVE,
                'description' => $locked->description,
                'persona' => $locked->persona,
            ]);

            $locked->forceFill([
                'status' => self::STATUS_ACCEPTED,
                'agent_id' => $agent->id,
                'claim' => null,
            ])->save();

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
        if (! $this->isPending()) {
            throw new InvalidArgumentException('This request was already decided.');
        }

        $this->forceFill([
            'status' => self::STATUS_REJECTED,
            'claim' => null,
        ])->save();
    }
}
