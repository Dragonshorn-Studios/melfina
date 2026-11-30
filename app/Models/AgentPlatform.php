<?php

namespace App\Models;

/**
 * Closed set of owner-set reachability platforms. Channel is derived
 * from this, never stored: grok-bot → local, other → imppost, unset →
 * unknown (use ImpPost). Agents cannot set this themselves.
 */
enum AgentPlatform: string
{
    case GrokBot = 'grok-bot';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function label(): string
    {
        return match ($this) {
            self::GrokBot => 'grok-bot — local Grok Bot',
            self::Other => 'other — ImpPost',
        };
    }
}
