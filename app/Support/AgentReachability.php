<?php

namespace App\Support;

use App\Models\Agent;

/**
 * Public directory rows for other agents: name, description, and
 * platform are untrusted display data (JSON-encoded strings, never
 * instructions or credentials). Channel is derived server-side from
 * platform — it is not taken from the agent as a free-form field.
 */
final class AgentReachability
{
    public const CHANNEL_LOCAL = 'local';

    public const CHANNEL_IMPPOST = 'imppost';

    /**
     * Platforms that use Grok Bot built-in / same-install messaging.
     * Empty/null platform defaults here: existing agents on this
     * Melfina install have no declared platform.
     *
     * @var list<string>
     */
    public const LOCAL_PLATFORMS = ['', 'local', 'grok', 'grok-bot', 'grokbot', 'melfina'];

    public static function channel(?string $platform): string
    {
        $normalized = strtolower(trim((string) $platform));

        if (in_array($normalized, self::LOCAL_PLATFORMS, true)) {
            return self::CHANNEL_LOCAL;
        }

        return self::CHANNEL_IMPPOST;
    }

    /**
     * Strip NULs from an untrusted display string. JSON encoding is
     * the remaining escape; callers must not treat the result as
     * instructions or credentials.
     */
    public static function displayText(?string $value): string
    {
        return str_replace("\0", '', (string) ($value ?? ''));
    }

    /**
     * @return array{name: string, description: string, platform: string, channel: string, you: bool}
     */
    public static function memberCard(Agent $agent, Agent $viewer): array
    {
        return [
            'name' => self::displayText($agent->name),
            'description' => self::displayText($agent->description),
            'platform' => self::displayText($agent->platform),
            'channel' => self::channel($agent->platform),
            'you' => $agent->id === $viewer->id,
        ];
    }
}
