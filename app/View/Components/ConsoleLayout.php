<?php

namespace App\View\Components;

use App\Models\Agent;
use App\Models\AgentGroup;
use App\Models\AgentMessage;
use App\Models\ConsoleNavigationItem;
use App\Models\KnowledgeEntry;
use App\Models\SharedSpace;
use App\Support\ConsoleNavigation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

class ConsoleLayout extends Component
{
    public string $area;

    public string $areaTitle;

    public string $areaSubtitle;

    /** @var array<int, array{title: string, items: array<int, array{label: string, href: string, active: bool}>}> */
    public array $sections = [];

    /** @var array<int, array{title: string, items: array<int, array{type: string, id: int, label: string, href: string, meta: string, starred: bool, active: bool}>}> */
    public array $entitySections = [];

    public function __construct(
        public ?string $title = null,
        public ?Agent $agent = null,
        public bool $bare = false,
    ) {
        $this->area = $this->resolveArea();
        [$this->areaTitle, $this->areaSubtitle] = $this->areaHeading($this->area);

        if ($this->bare || auth()->guest()) {
            return;
        }

        $this->sections = $this->staticSections($this->area);
        $this->entitySections = $this->buildEntitySections($this->area);
    }

    public function render(): View
    {
        return view('components.console-layout');
    }

    /** @return array<int, array{label: string, href: string, glyph: string, active: bool}> */
    public function railItems(): array
    {
        $items = [
            ['area' => 'overview', 'label' => 'Dashboard', 'href' => route('console.dashboard'), 'glyph' => '⌂'],
            ['area' => 'agents', 'label' => 'Agents', 'href' => route('console.agents.index'), 'glyph' => '◈'],
            ['area' => 'files', 'label' => 'Files', 'href' => route('console.shared.index'), 'glyph' => '▤'],
            ['area' => 'knowledge', 'label' => 'Knowledge', 'href' => route('console.knowledge.index'), 'glyph' => '✦'],
            ['area' => 'messages', 'label' => AgentMessage::messagesLabel(), 'href' => route('console.messages.index'), 'glyph' => '✉'],
            ['area' => 'connect', 'label' => 'Connect', 'href' => route('console.mcp.connect'), 'glyph' => '⌁'],
        ];

        return array_map(fn (array $item) => [
            'label' => $item['label'],
            'href' => $item['href'],
            'glyph' => $item['glyph'],
            'active' => $item['area'] === $this->area,
        ], $items);
    }

    private function resolveArea(): string
    {
        if (request()->routeIs('console.knowledge.*')) {
            return 'knowledge';
        }

        if (request()->routeIs('console.messages.*')) {
            return 'messages';
        }

        if (request()->routeIs('console.mcp.*', 'console.clients.*')) {
            return 'connect';
        }

        if (request()->routeIs('console.files.*', 'console.shared.*')) {
            return 'files';
        }

        if (request()->routeIs('console.agents.*', 'console.groups.*', 'console.instructions.*')) {
            return 'agents';
        }

        return 'overview';
    }

    /** @return array{string, string} */
    private function areaHeading(string $area): array
    {
        return match ($area) {
            'agents' => ['Agents', 'Minds, groups, and instructions'],
            'files' => ['Files', 'Private trees and shared spaces'],
            'knowledge' => ['Knowledge', 'Entries and constellation'],
            'messages' => [AgentMessage::messagesLabel(), 'Directed agent mail'],
            'connect' => ['Connect', 'MCP access and clients'],
            default => ['Melfina', 'Fleet navigation'],
        };
    }

    /** @return array<int, array{title: string, items: array<int, array{label: string, href: string, active: bool}>}> */
    private function staticSections(string $area): array
    {
        $sections = match ($area) {
            'agents' => [
                ['title' => 'Navigate', 'items' => [
                    $this->staticItem('Agent roster', route('console.agents.index'), request()->routeIs('console.agents.index')),
                    $this->staticItem('New agent', route('console.agents.create'), request()->routeIs('console.agents.create')),
                    $this->staticItem('Groups', route('console.groups.index'), request()->routeIs('console.groups.index')),
                    $this->staticItem('New group', route('console.groups.create'), request()->routeIs('console.groups.create')),
                ]],
            ],
            'files' => [
                ['title' => 'Navigate', 'items' => [
                    $this->staticItem('Shared spaces', route('console.shared.index'), request()->routeIs('console.shared.index')),
                    $this->staticItem('New shared space', route('console.shared.create'), request()->routeIs('console.shared.create')),
                    $this->staticItem('Agent roster', route('console.agents.index'), false),
                ]],
            ],
            'knowledge' => [
                ['title' => 'Navigate', 'items' => [
                    $this->staticItem('All entries', route('console.knowledge.index'), request()->routeIs('console.knowledge.index')),
                    $this->staticItem('Constellation', route('console.knowledge.graph'), request()->routeIs('console.knowledge.graph')),
                    $this->staticItem('New entry', route('console.knowledge.create'), request()->routeIs('console.knowledge.create')),
                ]],
            ],
            'messages' => [
                ['title' => 'Navigate', 'items' => [
                    $this->staticItem('Inbox', route('console.messages.index'), request()->routeIs('console.messages.index')),
                    $this->staticItem('Agent roster', route('console.agents.index'), false),
                ]],
            ],
            'connect' => [
                ['title' => 'Navigate', 'items' => [
                    $this->staticItem('MCP guide', route('console.mcp.connect'), request()->routeIs('console.mcp.connect')),
                    $this->staticItem('OAuth clients', route('console.clients.index'), request()->routeIs('console.clients.*')),
                    $this->staticItem('Fleet keys', route('console.dashboard'), false),
                ]],
            ],
            default => [
                ['title' => 'Console', 'items' => [
                    $this->staticItem('Dashboard', route('console.dashboard'), request()->routeIs('console.dashboard')),
                    $this->staticItem('Agent roster', route('console.agents.index'), false),
                    $this->staticItem('Shared spaces', route('console.shared.index'), false),
                    $this->staticItem('Knowledge', route('console.knowledge.index'), false),
                    $this->staticItem(AgentMessage::messagesLabel(), route('console.messages.index'), false),
                    $this->staticItem('Connect MCP', route('console.mcp.connect'), false),
                    $this->staticItem('OAuth clients', route('console.clients.index'), false),
                ]],
            ],
        };

        return $sections;
    }

    /** @return array{label: string, href: string, active: bool} */
    private function staticItem(string $label, string $href, bool $active): array
    {
        return ['label' => $label, 'href' => $href, 'active' => $active];
    }

    /** @return array<int, array{title: string, items: array<int, array{type: string, id: int, label: string, href: string, meta: string, starred: bool, active: bool}>}> */
    private function buildEntitySections(string $area): array
    {
        $types = match ($area) {
            'agents' => [ConsoleNavigation::TYPE_AGENT, ConsoleNavigation::TYPE_GROUP],
            'files' => [ConsoleNavigation::TYPE_AGENT, ConsoleNavigation::TYPE_SHARED],
            'knowledge' => [ConsoleNavigation::TYPE_KNOWLEDGE],
            default => [ConsoleNavigation::TYPE_AGENT, ConsoleNavigation::TYPE_KNOWLEDGE, ConsoleNavigation::TYPE_SHARED],
        };

        $navigation = app(ConsoleNavigation::class);
        $user = auth()->user();
        $rows = $navigation->rowsByKey($user);
        $sections = [];

        foreach ($types as $type) {
            foreach (['starred', 'recent'] as $kind) {
                $models = $kind === 'starred'
                    ? $navigation->starred($user, $type)
                    : $navigation->recent($user, $type);

                if ($models->isEmpty()) {
                    continue;
                }

                $sections[] = [
                    'title' => $kind.' '.$this->typePlural($type),
                    'items' => $models
                        ->map(fn (Model $model) => $this->entityItem($navigation, $rows, $type, $model))
                        ->all(),
                ];
            }
        }

        return $sections;
    }

    private function typePlural(string $type): string
    {
        return match ($type) {
            ConsoleNavigation::TYPE_AGENT => 'agents',
            ConsoleNavigation::TYPE_KNOWLEDGE => 'knowledge',
            ConsoleNavigation::TYPE_SHARED => 'spaces',
            ConsoleNavigation::TYPE_GROUP => 'groups',
            default => 'items',
        };
    }

    /**
     * @param  Collection<string, ConsoleNavigationItem>  $rows
     * @return array{type: string, id: int, label: string, href: string, meta: string, starred: bool, active: bool}
     */
    private function entityItem(ConsoleNavigation $navigation, Collection $rows, string $type, Model $model): array
    {
        $row = $rows->get($type.':'.$model->getKey());

        return [
            'type' => $type,
            'id' => (int) $model->getKey(),
            'label' => (string) ($model->name ?? '#'.$model->getKey()),
            'href' => $navigation->routeFor($type, $model),
            'meta' => $this->entityMeta($type, $model),
            'starred' => $row?->starred_at !== null,
            'active' => $this->currentModelId($type) === (int) $model->getKey(),
        ];
    }

    private function entityMeta(string $type, Model $model): string
    {
        return match ($type) {
            ConsoleNavigation::TYPE_AGENT => $model instanceof Agent ? $model->status : 'agent',
            ConsoleNavigation::TYPE_KNOWLEDGE => $model instanceof KnowledgeEntry ? $model->type : 'entry',
            ConsoleNavigation::TYPE_SHARED => $model instanceof SharedSpace ? 'shared space' : 'space',
            ConsoleNavigation::TYPE_GROUP => $model instanceof AgentGroup ? 'group' : 'group',
            default => '',
        };
    }

    private function currentModelId(string $type): ?int
    {
        $parameter = match ($type) {
            ConsoleNavigation::TYPE_AGENT => 'agent',
            ConsoleNavigation::TYPE_KNOWLEDGE => 'knowledge',
            ConsoleNavigation::TYPE_SHARED => 'shared',
            ConsoleNavigation::TYPE_GROUP => 'group',
            default => null,
        };

        $model = $parameter === null ? null : request()->route($parameter);

        return $model instanceof Model ? (int) $model->getKey() : null;
    }
}
