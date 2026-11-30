<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesAgent;
use App\Models\AgentGroup;
use App\Support\AgentReachability;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('list_my_groups')]
#[Description('List the owner-managed agent groups you belong to. This is membership, not shared-space ACL — list_shared still lists space names and paths only, never members or grants.')]
class ListMyGroups extends Tool
{
    use ResolvesAgent;

    /**
     * Handle the tool request.
     */
    public function handle(Request $request): Response
    {
        $groups = $this->agent()->groups()
            ->orderBy('name')
            ->get(['agent_groups.id', 'agent_groups.name'])
            ->map(fn (AgentGroup $group): array => [
                'name' => AgentReachability::displayText($group->name),
            ])
            ->values()
            ->all();

        return $this->jsonResponse(['groups' => $groups]);
    }

    /**
     * Get the tool's input schema.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return $this->personaSchema($schema);
    }
}
