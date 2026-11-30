<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AgentPlatform;

/**
 * Public directory rows for other agents. Name and description are
 * owner- or agent-set display data (JSON-encoded, never instructions
 * or credentials). Platform is an owner-set closed value; channel is
 * derived server-side from it — never taken as a free-form field.
 */
final class AgentReachability
{
    public const CHANNEL_LOCAL = 'local';

    public const CHANNEL_IMPPOST = 'imppost';

    public const CHANNEL_UNKNOWN = 'unknown';

    public static function channel(?string $platform): string
    {
        return match (AgentPlatform::tryFrom((string) $platform)) {
            AgentPlatform::GrokBot => self::CHANNEL_LOCAL,
            AgentPlatform::Other => self::CHANNEL_IMPPOST,
            default => self::CHANNEL_UNKNOWN,
        };
    }

    /**
     * @return array{name: string, description: string, platform: string|null, channel: string, you: bool}
     */
    public static function memberCard(Agent $agent, Agent $viewer): array
    {
        return [
            'name' => $agent->name,
            'description' => $agent->description ?? '',
            'platform' => $agent->platform,
            'channel' => self::channel($agent->platform),
            'you' => $agent->id === $viewer->id,
        ];
    }
}
