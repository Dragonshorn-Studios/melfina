<?php

namespace App\Mcp\Tools;

use App\Models\AgentRegistration;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Facades\RateLimiter;
use JsonException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get_registration_status')]
#[Description('Check a self-registration request. Pass the id returned by request_registration, or the name you submitted. Returns pending, accepted, or rejected. A pending or rejected request still grants no access.')]
class GetRegistrationStatus extends Tool
{
    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $request->validate([
            'id' => ['nullable', 'string', 'uuid'],
            'name' => ['nullable', 'string', 'max:'.AgentRegistration::NAME_MAX],
        ]);

        $rateKey = AgentRegistration::callerRateKey('status');

        if (RateLimiter::tooManyAttempts($rateKey, AgentRegistration::STATUS_LIMIT_PER_MINUTE)) {
            return Response::error('Registration status rate limit exceeded. Try again in '.RateLimiter::availableIn($rateKey).' seconds.');
        }

        RateLimiter::hit($rateKey, 60);

        $id = $request->get('id');
        $name = $request->get('name');

        if (! is_string($id) && ! is_string($name)) {
            return Response::error('Pass id or name to look up a registration request.');
        }

        $registration = is_string($id)
            ? AgentRegistration::query()->where('uuid', $id)->first()
            : AgentRegistration::query()->where('name', $name)->latest('id')->first();

        if ($registration === null) {
            return Response::error('No registration request found.');
        }

        return $this->jsonResponse([
            'id' => $registration->uuid,
            'name' => $registration->name,
            'status' => $registration->status,
        ]);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('Request id returned by request_registration.'),
            'name' => $schema->string()->description('The agent name you submitted, if you no longer have the id.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jsonResponse(array $payload): Response
    {
        try {
            return Response::text(json_encode($payload, JSON_THROW_ON_ERROR));
        } catch (JsonException) {
            return Response::error('Failed to encode the response.');
        }
    }
}
