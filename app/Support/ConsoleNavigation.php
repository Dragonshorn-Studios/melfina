<?php

namespace App\Support;

use App\Models\Agent;
use App\Models\AgentGroup;
use App\Models\ConsoleNavigationItem;
use App\Models\KnowledgeEntry;
use App\Models\SharedSpace;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

class ConsoleNavigation
{
    public const TYPE_AGENT = 'agent';

    public const TYPE_KNOWLEDGE = 'knowledge';

    public const TYPE_SHARED = 'shared';

    public const TYPE_GROUP = 'group';

    private const MODELS = [
        self::TYPE_AGENT => Agent::class,
        self::TYPE_KNOWLEDGE => KnowledgeEntry::class,
        self::TYPE_SHARED => SharedSpace::class,
        self::TYPE_GROUP => AgentGroup::class,
    ];

    /** @var array<int, Collection<string, ConsoleNavigationItem>> */
    private array $rowsByUser = [];

    /** @return array<int, string> */
    public static function types(): array
    {
        return array_keys(self::MODELS);
    }

    /** @return class-string<Model>|null */
    public static function modelClass(string $type): ?string
    {
        return self::MODELS[$type] ?? null;
    }

    public function typeForModel(Model $model): ?string
    {
        foreach (self::MODELS as $type => $class) {
            if ($model instanceof $class) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Record an owner opening an entity page. Star state is deliberately
     * absent from the update payload so touching a row never clears it.
     */
    public function touch(User $user, Model $model): void
    {
        $type = $this->typeForModel($model);

        if ($type === null) {
            return;
        }

        ConsoleNavigationItem::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'item_type' => $type,
                'item_id' => $model->getKey(),
            ],
            ['last_viewed_at' => now()],
        );

        unset($this->rowsByUser[$user->id]);
    }

    public function toggleStar(User $user, Model $model): bool
    {
        $type = $this->typeForModel($model);

        if ($type === null) {
            throw new InvalidArgumentException('Unsupported console navigation model.');
        }

        $item = ConsoleNavigationItem::query()->firstOrCreate([
            'user_id' => $user->id,
            'item_type' => $type,
            'item_id' => $model->getKey(),
        ]);

        $item->starred_at = $item->starred_at === null ? now() : null;
        $item->save();

        unset($this->rowsByUser[$user->id]);

        return $item->starred_at !== null;
    }

    /**
     * All navigation rows for one owner, keyed as `type:id` for cheap
     * starred-state lookup while rendering the shell.
     *
     * @return Collection<string, ConsoleNavigationItem>
     */
    public function rowsByKey(User $user): Collection
    {
        return $this->rowsByUser[$user->id] ??= ConsoleNavigationItem::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy(fn (ConsoleNavigationItem $item) => $item->item_type.':'.$item->item_id);
    }

    /** @return Collection<int, Model> */
    public function starred(User $user, string $type, int $limit = 5): Collection
    {
        return $this->orderedModels($user, $type, 'starred_at', $limit);
    }

    /** @return Collection<int, Model> */
    public function recent(User $user, string $type, int $limit = 5): Collection
    {
        return $this->orderedModels($user, $type, 'last_viewed_at', $limit);
    }

    /** @return Collection<int, Model> */
    private function orderedModels(User $user, string $type, string $field, int $limit): Collection
    {
        $class = self::modelClass($type);

        if ($class === null) {
            return collect();
        }

        $rows = $this->rowsByKey($user)
            ->filter(fn (ConsoleNavigationItem $row) => $row->item_type === $type && $row->{$field} !== null)
            ->sortByDesc(fn (ConsoleNavigationItem $row) => $row->{$field})
            ->values();

        if ($rows->isEmpty()) {
            return collect();
        }

        $models = $class::query()
            ->whereIn('id', $rows->pluck('item_id'))
            ->get()
            ->keyBy('id');

        $missingIds = $rows->pluck('item_id')->diff($models->keys())->values();

        if ($missingIds->isNotEmpty()) {
            ConsoleNavigationItem::query()
                ->where('user_id', $user->id)
                ->where('item_type', $type)
                ->whereIn('item_id', $missingIds)
                ->delete();

            $rows = $rows->reject(fn (ConsoleNavigationItem $row) => in_array($row->item_id, $missingIds->all()))->values();

            if (isset($this->rowsByUser[$user->id])) {
                $this->rowsByUser[$user->id] = $this->rowsByUser[$user->id]
                    ->reject(fn (ConsoleNavigationItem $row) => $row->item_type === $type && in_array($row->item_id, $missingIds->all()))
                    ->keyBy(fn (ConsoleNavigationItem $item) => $item->item_type.':'.$item->item_id);
            }
        }

        return $rows
            ->map(fn (ConsoleNavigationItem $row) => $models->get($row->item_id))
            ->filter()
            ->take($limit)
            ->values();
    }

    public function routeFor(string $type, Model $model): string
    {
        return match ($type) {
            self::TYPE_AGENT => route('console.agents.show', $model),
            self::TYPE_KNOWLEDGE => route('console.knowledge.edit', $model),
            self::TYPE_SHARED => route('console.shared.show', $model),
            self::TYPE_GROUP => route('console.groups.edit', $model),
            default => throw new InvalidArgumentException('Unsupported console navigation type.'),
        };
    }
}
