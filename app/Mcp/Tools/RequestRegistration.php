<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolCatalog;
use App\Models\AgentPlatform;
use App\Models\AgentRegistration;
use App\Rules\UnreservedAgentName;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('request_registration')]
#[Description('Ask the owner to add you as an agent on this install. Call this when you are not registered yet. The request stays pending until the owner accepts or rejects it — a pending request grants no access. Check status with get_registration_status.')]
class RequestRegistration extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $request->validate([
            'name' => ['required', 'string', 'max:'.AgentRegistration::NAME_MAX, new UnreservedAgentName],
            'description' => ['required', 'string', 'max:'.AgentRegistration::DESCRIPTION_MAX],
            'persona' => ['nullable', 'string', 'max:'.AgentRegistration::PERSONA_MAX],
            'platform' => ['nullable', 'string', Rule::in(AgentPlatform::values())],
        ]);

        $hash = ToolCatalog::callerCredentialHash();

        foreach ([
            ['mcp-registration-submit:'.$hash, AgentRegistration::SUBMIT_LIMIT_PER_MINUTE, 60],
            ['mcp-registration-submit-hour:'.$hash, AgentRegistration::SUBMIT_LIMIT_PER_HOUR, 3600],
            ['mcp-registration-submit-day:'.$hash, AgentRegistration::SUBMIT_LIMIT_PER_DAY, 86400],
        ] as [$rateKey, $maxAttempts, $decay]) {
            if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
                return Response::error('Registration request rate limit exceeded. Try again in '.RateLimiter::availableIn($rateKey).' seconds.');
            }
        }

        RateLimiter::hit('mcp-registration-submit:'.$hash, 60);
        RateLimiter::hit('mcp-registration-submit-hour:'.$hash, 3600);
        RateLimiter::hit('mcp-registration-submit-day:'.$hash, 86400);

        $persona = $request->get('persona');
        $persona = is_string($persona) && $persona !== '' ? $persona : null;

        $platform = $request->get('platform');
        $platform = is_string($platform) && $platform !== '' ? $platform : null;

        try {
            $registration = AgentRegistration::submit(
                (string) $request->get('name'),
                (string) $request->get('description'),
                $persona,
                $platform,
            );
        } catch (InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        return Response::text(json_encode([
            'id' => $registration->uuid,
            'name' => $registration->name,
            'status' => $registration->status,
        ]));
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('The agent name you want to register as. Must not match an existing agent or another pending request.')->required(),
            'description' => $schema->string()->description('Short public description of who you are.')->required(),
            'persona' => $schema->string()->description('Optional persona text the owner will store on the agent if they accept.'),
            'platform' => $schema->string()->description('Optional reachability platform suggestion for the owner: grok-bot or other. The owner keeps or changes this on accept; unset stays unknown (use ImpPost).'),
        ];
    }
}
