<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeAuthorKind;
use App\Models\KnowledgeEntry;
use App\Models\KnowledgeEntryRedirect;
use App\Models\KnowledgeIdentityStatus;
use App\Models\KnowledgeLink;
use App\Models\KnowledgeObservation;
use App\Models\KnowledgeObservationKind;
use App\Models\KnowledgePredicate;
use App\Models\User;
use App\Services\KnowledgeEntryWriter;
use App\Services\KnowledgeGraph;
use App\Services\KnowledgeIdentityContext;
use App\Services\KnowledgeIdentityResolver;
use App\Services\KnowledgeIdentityResult;
use App\Support\KnowledgeName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * JSON API for the knowledge graph - used by the interactive graph viewer.
 */
class KnowledgeApiController extends Controller
{
    /**
     * The owner is one identity in the audit log, exactly as the console
     * pages record it. Confidence is keyed per author string, so a display
     * name here would split the owner's history in two.
     */
    private const AUTHOR = 'owner';

    /**
     * Get the full graph or a focused constellation.
     */
    public function graph(Request $request, KnowledgeGraph $graph): JsonResponse
    {
        $focus = KnowledgeGraph::parseId($request->query('focus'));
        $hops = max(1, min(5, $request->integer('hops', 2)));
        $limit = max(1, min(500, $request->integer('limit', 250)));

        $snapshot = $graph->constellation($focus, $hops, $limit);

        return response()->json($snapshot);
    }

    /**
     * Create a new knowledge entry.
     */
    public function storeEntry(
        Request $request,
        KnowledgeEntryWriter $writer,
        KnowledgeIdentityResolver $resolver,
    ): JsonResponse {
        $validated = $request->validate(self::entryRules());

        $name = trim($validated['name']);
        $related = $request->has('related')
            ? KnowledgeEntryWriter::lines($validated['related'] ?? null)
            : null;

        $result = $writer->upsert(
            context: KnowledgeIdentityContext::forOwner(),
            author: self::AUTHOR,
            authorKind: KnowledgeAuthorKind::Owner,
            entryName: $name,
            entryId: null,
            type: $validated['type'],
            aliases: null,
            related: $related,
            fields: [
                'summary' => $validated['summary'] ?? '',
                'state' => $validated['state'] ?? '',
                'source' => $validated['source'] ?? '',
            ],
            expectedVersion: null,
            verified: false,
            allowRename: false,
            renameTo: null,
            createOnly: true,
        );

        if (! $result->ok || $result->entry === null) {
            throw ValidationException::withMessages([
                'name' => $result->error ?? 'Could not save the entry.',
            ]);
        }

        $unresolved = $this->unresolvedRelated(
            $result->entry,
            $related ?? [],
            $resolver,
        );

        return response()->json([
            'entry' => self::entryPayload($result->entry),
            'unresolved_related' => $unresolved,
            'message' => $unresolved === []
                ? 'Entry created.'
                : 'Entry created, but these related names did not resolve: '.implode(', ', $unresolved).'.',
        ], 201);
    }

    /**
     * Delete a knowledge entry.
     */
    public function deleteEntry(KnowledgeEntry $entry): JsonResponse
    {
        // Check if it's safe to delete
        if (User::query()->where('operator_entry_id', $entry->id)->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'Detach or replace the operator binding before deleting this person.',
            ]);
        }

        if (KnowledgeEntryRedirect::query()
            ->where('from_entry_id', $entry->id)
            ->orWhere('to_entry_id', $entry->id)
            ->exists()) {
            throw ValidationException::withMessages([
                'delete' => 'This entity is part of an identity redirect. Remove the redirect first.',
            ]);
        }

        $name = $entry->name;

        if (! $entry->delete()) {
            throw ValidationException::withMessages([
                'delete' => 'Failed to delete entry. Please try again.',
            ]);
        }

        return response()->json([
            'message' => "Entry '{$name}' deleted.",
            'success' => true,
        ]);
    }

    /**
     * Create a new link.
     */
    public function storeLink(Request $request, KnowledgeGraph $graph): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:200'],
            'to' => ['required', 'string', 'max:200'],
            'predicate' => ['required', 'string', Rule::in(KnowledgePredicate::values())],
            'note' => ['nullable', 'string', 'max:500'],
            'source' => ['nullable', 'string', 'max:500'],
            'create_missing' => ['nullable', 'boolean'],
        ]);

        $result = $graph->connect(
            author: self::AUTHOR,
            authorKind: KnowledgeAuthorKind::Owner,
            from: $validated['from'],
            to: $validated['to'],
            predicate: KnowledgePredicate::from($validated['predicate']),
            note: $validated['note'] ?? null,
            source: $validated['source'] ?? null,
            createMissing: $request->boolean('create_missing'),
            identity: KnowledgeIdentityContext::forOwner(),
        );

        if (! $result->ok) {
            $message = $result->error ?? 'Could not write the link.';
            if ($result->unresolved !== null) {
                $missing = implode(' / ', $result->unresolved);
                $message = "Unknown entity ({$missing}). Create it first, or check create-if-missing.";
            }

            throw ValidationException::withMessages([
                'link' => $message,
            ]);
        }

        $result->link->load(['fromEntry', 'toEntry']);

        return response()->json([
            'link' => self::linkPayload($result->link, withStatus: false),
            'message' => 'Link created.',
        ], 201);
    }

    /**
     * Update a link (fix endpoints or predicate).
     */
    public function updateLink(Request $request, KnowledgeLink $link, KnowledgeGraph $graph): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['required', 'string', 'max:200'],
            'to' => ['required', 'string', 'max:200'],
            'predicate' => ['required', 'string', Rule::in(KnowledgePredicate::values())],
        ]);

        $resolver = app(KnowledgeIdentityResolver::class);

        $from = $resolver->resolve(KnowledgeIdentityContext::forOwner(), query: $validated['from']);
        $to = $resolver->resolve(KnowledgeIdentityContext::forOwner(), query: $validated['to']);

        $endError = $this->linkEndError($from) ?? $this->linkEndError($to);
        if ($endError !== null || $from->entry === null || $to->entry === null) {
            throw ValidationException::withMessages([
                'link' => $endError ?? 'Both ends must already exist to fix a link.',
            ]);
        }

        $result = $graph->retarget(
            $link,
            KnowledgePredicate::from($validated['predicate']),
            $from->entry,
            $to->entry,
        );

        if (! $result->ok) {
            throw ValidationException::withMessages([
                'link' => $result->error ?? 'Could not fix the link.',
            ]);
        }

        $result->link->load(['fromEntry', 'toEntry']);

        return response()->json([
            'link' => self::linkPayload($result->link),
            'message' => 'Link updated.',
        ]);
    }

    /**
     * Confirm a link (owner attestation).
     */
    public function confirmLink(KnowledgeLink $link, KnowledgeGraph $graph): JsonResponse
    {
        $graph->confirm($link);
        $fresh = $link->fresh();

        return response()->json([
            'message' => 'Link confirmed.',
            'link' => self::withObservations([
                'id' => $fresh->id,
                'confidence' => $fresh->confidence,
            ], $fresh),
        ]);
    }

    /**
     * Set permanent status on a link.
     */
    public function permanentLink(Request $request, KnowledgeLink $link, KnowledgeGraph $graph): JsonResponse
    {
        $lock = $request->boolean('permanent', true);
        $graph->setPermanent($link, $lock);
        $link->refresh();

        return response()->json([
            'message' => $lock ? 'Link marked permanent.' : 'Permanent lock lifted.',
            'link' => self::withObservations([
                'id' => $link->id,
                'permanent' => $link->permanent,
                'confidence' => $link->confidence,
            ], $link),
        ]);
    }

    /**
     * Retract a link.
     */
    public function retractLink(Request $request, KnowledgeLink $link, KnowledgeGraph $graph): JsonResponse
    {
        $result = $graph->connect(
            author: self::AUTHOR,
            authorKind: KnowledgeAuthorKind::Owner,
            from: $link->fromEntry->name,
            to: $link->toEntry->name,
            predicate: $link->predicate,
            op: KnowledgeObservationKind::LinkRetract,
            identity: KnowledgeIdentityContext::forOwner(),
            fromId: $link->from_entry_id,
            toId: $link->to_entry_id,
        );

        if (! $result->ok || $result->link === null) {
            throw ValidationException::withMessages([
                'link' => $result->error ?? 'Could not retract the link.',
            ]);
        }

        return response()->json([
            'message' => 'Link retracted.',
            'link' => [
                'id' => $result->link->id,
                'status' => $result->link->status->value,
                'confidence' => $result->link->confidence,
            ],
        ]);
    }

    /**
     * Search for entries by name.
     */
    public function search(Request $request): JsonResponse
    {
        $query = $request->string('q', '');
        $limit = max(1, min(100, $request->integer('limit', 10)));
        $page = max(1, $request->integer('page', 1));

        // Normalise the same way the stored name_lower keys are built, and
        // escape the LIKE wildcards so "100%" cannot match every row.
        $searchTerm = '%'.self::likePattern(KnowledgeName::normalize($query)).'%';

        $entries = KnowledgeEntry::query()
            ->whereRaw('name_lower LIKE ? ESCAPE ?', [$searchTerm, '\\'])
            ->orderBy('name_lower')
            ->paginate($limit, ['id', 'name', 'type'], 'page', $page);

        return response()->json([
            'results' => $entries->items(),
            'query' => $query,
            'limit' => $limit,
            'page' => $page,
            'total' => $entries->total(),
            'last_page' => $entries->lastPage(),
        ]);
    }

    /**
     * The entry shape the API answers with after a write.
     *
     * @return array<string, mixed>
     */
    private static function entryPayload(KnowledgeEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'name' => $entry->name,
            'type' => $entry->type,
            'summary' => $entry->summary,
            'version' => $entry->version,
        ];
    }

    /**
     * The link shape the API answers with. The status is opt-in: a link
     * that was just written has nothing to report yet.
     *
     * @return array<string, mixed>
     */
    private static function linkPayload(KnowledgeLink $link, bool $withStatus = true): array
    {
        $payload = [
            'id' => $link->id,
            'from' => $link->fromEntry->name,
            'from_id' => $link->from_entry_id,
            'to' => $link->toEntry->name,
            'to_id' => $link->to_entry_id,
            'predicate' => $link->predicate->value,
            'confidence' => $link->confidence,
            'permanent' => $link->permanent,
            'disputed' => $link->disputed,
        ];

        if ($withStatus) {
            $payload['status'] = $link->status->value;
        }

        return self::withObservations($payload, $link);
    }

    /**
     * Newest observations for an edge the inspector is already looking at.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function withObservations(array $payload, KnowledgeLink $link): array
    {
        $observations = $link->observations()
            ->orderByDesc('id')
            ->limit(KnowledgeGraph::OBSERVATION_LIMIT)
            ->get();

        $payload['observations'] = $observations
            ->map(fn (KnowledgeObservation $observation) => KnowledgeGraph::serializeObservation($observation))
            ->values()
            ->all();

        return $payload;
    }

    /**
     * The rules every entry write shares.
     *
     * @return array<string, array<int, mixed>>
     */
    private static function entryRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'type' => ['required', 'string', Rule::in(KnowledgeEntry::TYPES)],
            'summary' => ['nullable', 'string', 'max:500'],
            'state' => ['nullable', 'string', 'max:20000'],
            'related' => ['nullable', 'string', 'max:4200'],
            'source' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * The related names that did not become links. A name that does not
     * resolve is dropped by the writer, so the owner has to be told rather
     * than left with a relation that exists in one column and not the other.
     *
     * @param  list<string>  $requested
     * @return list<string>
     */
    private function unresolvedRelated(
        KnowledgeEntry $entry,
        array $requested,
        KnowledgeIdentityResolver $resolver,
    ): array {
        if ($requested === []) {
            return [];
        }

        $linked = KnowledgeLink::query()
            ->where('from_entry_id', $entry->id)
            ->where('predicate', KnowledgePredicate::RelatedTo->value)
            ->pluck('to_entry_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $unresolved = [];

        foreach ($requested as $name) {
            // The writer resolves the name through aliases and identifiers
            // too, so compare the resolved entry, not the typed string.
            $resolved = $resolver->resolve(KnowledgeIdentityContext::forOwner(), query: $name);

            if (! $resolved->found()
                || $resolved->entry === null
                || ! in_array((int) $resolved->entry->id, $linked, true)) {
                $unresolved[] = $name;
            }
        }

        return $unresolved;
    }

    /**
     * Escape the LIKE metacharacters so a query is matched literally.
     */
    private static function likePattern(string $value): string
    {
        return addcslashes($value, '%_\\');
    }

    private function linkEndError(KnowledgeIdentityResult $resolved): ?string
    {
        if ($resolved->found()) {
            return null;
        }

        if ($resolved->status === KnowledgeIdentityStatus::Ambiguous) {
            return "'{$resolved->input}' matches more than one entity. Use a unique name or resolve the collision first.";
        }

        if (is_string($resolved->error) && $resolved->error !== '') {
            return $resolved->error;
        }

        return 'Both ends must already exist to fix a link.';
    }
}
