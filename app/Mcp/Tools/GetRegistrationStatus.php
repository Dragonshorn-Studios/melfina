<?php

namespace App\Mcp\Tools;

use App\Models\AgentRegistration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get_registration_status')]
#[Description('Check a self-registration request by the id returned from request_registration. Returns pending, accepted, or rejected. A pending or rejected request still grants no access.')]
class GetRegistrationStatus extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $request->validate([
            'id' => ['required', 'string', 'uuid'],
        ]);

        $token = request()->bearerToken();
        if (! is_string($token) || $token === '') {
            $password = request()->getPassword();
            $token = is_string($password) ? $password : '';
        }
        $rateKey = 'mcp-registration-status:'.hash('sha256', $token);

        if (RateLimiter::tooManyAttempts($rateKey, AgentRegistration::STATUS_LIMIT_PER_MINUTE)) {
            return Response::error('Registration status rate limit exceeded. Try again in '.RateLimiter::availableIn($rateKey).' seconds.');
        }

        RateLimiter::hit($rateKey, 60);

        $registration = AgentRegistration::query()->where('uuid', $request->get('id'))->first();

        if ($registration === null) {
            return Response::error('No registration request found.');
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
            'id' => $schema->string()->description('Request id returned by request_registration. Status is looked up by this id only.')->required(),
            'name' => $schema->string()->description('Your agent name when the connection uses a fleet key. Ignored for lookup — pass id.'),
        ];
    }
}
