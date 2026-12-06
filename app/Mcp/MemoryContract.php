<?php

namespace App\Mcp;

/**
 * Live MCP memory-routing and knowledge-hygiene contract.
 *
 * This is the single source for initialize instructions, write-tool
 * descriptions, and the umbrella-skill bullets. Generated HTTP skills
 * inherit the tool descriptions through ToolCatalog. Human-facing
 * examples live in docs/knowledge-graph.md — keep that file consistent
 * with this class; do not fork a second protocol copy.
 */
final class MemoryContract
{
    /**
     * MCP initialize instructions. Wired through MelfinaServer's
     * #[Instructions] attribute so every client hears this without a
     * client-specific system prompt.
     */
    public const SERVER = <<<'TXT'
You are connected to your own private Melfina brain. Every tool is scoped to the agent whose key authenticated this request: the file and instruction tools only see and touch your own tree, and the shared tools only reach folders you hold an ACL grant on. When the connection uses a shared fleet key, pass your agent name as the `name` argument on every tool call — that is how Melfina knows which imp you are.

Memory routing: private files (write_file) are the default for working notes, plans, checklists, task state, hypotheses, recommendations, drafts, and research reports. Shared files (write_shared) hold supporting documents other agents need that are not themselves canonical structured knowledge. The knowledge graph is a shared, curated collection of durable reusable facts, established decisions, meaningful entities, and supported relationships — not a scratchpad. A recommendation is not a decision; a proposed plan is not evidence that something happened. Do not promote speculative or agent-generated judgments to established facts. You may extract a concise, independently supported durable fact from research, or record an actually confirmed decision; keep the supporting analysis in files and cite provenance. Graph writes apply immediately: there is no proposal queue and no owner-approval step for normal knowledge operations.

Before a graph write, look up or search existing entities, reuse canonical names and aliases, update existing entries, and pass expected_version when updating an entry you already read. Record meaningful provenance; distinguish observed facts from uncertainty; never mark an entry verified without verification. Use typed relationships only when supported by evidence — co-occurrence in a discussion is not a relationship. Link confidence is a score based on recorded assertions by author; it does not compare sources. Before knowledge_connect, look up the link and skip reasserting it from evidence already recorded on that edge — replaying a deploy log, ticket, or note already attached is not independent corroboration. Do not create speculative stub entities. Prefer concise entity state over transcript dumps, entire reports, temporary task status, or duplicate knowledge.

Internal nouns first, internet second: when an unfamiliar proper noun, codename, project, service, person, or convention comes up, call knowledge_lookup before reaching for external search. Follow typed links in the lookup neighborhood to connect the dots; write new connections with knowledge_connect plus the event data that justifies them — do not overwrite wiki state with a link. Non-text files (images, PDFs, any binary bytes) go through write_file_binary and read_file_binary — or the raw PUT/GET /api/files/{path} endpoints for payloads over ~1 MB.
TXT;

    public const WRITE_FILE = 'Write a file to your private file tree (overwrites existing content). Default destination for your own working notes, plans, checklists, task state, hypotheses, recommendations, drafts, and research reports — not the knowledge graph. Pass `content` for text; pass `content_base64` (+ optional `mime`) for binary — UTF-8 text stays a text file either way. For large binaries prefer PUT /api/files/{path}, which takes raw bytes without base64.';

    public const WRITE_FILE_BINARY = 'Write a binary file (image, PDF, any non-text bytes) to your private file tree. Binaries stay in files — they are not knowledge-graph entries. Send the raw bytes in `content_base64` (base64-encoded); the stored mime is always sniffed from the actual bytes, so a wrong `mime` claim cannot stick. UTF-8 text written this way still lands as a normal text file. For payloads over ~1 MB prefer `PUT /api/files/{path}` — raw bytes, no base64 overhead.';

    public const WRITE_SHARED = 'Write a file into a shared space you have a write grant on (overwrites existing content). Use this for supporting documents and collaborative work other agents need that is not itself canonical structured knowledge. Working notes default to write_file; durable facts and confirmed decisions belong in the knowledge graph. Pass `content` for text; pass `content_base64` (+ optional `mime`) for binary — UTF-8 text stays a text file either way. For large binaries prefer PUT /api/shared/{space}/files/{path}, which takes raw bytes without base64.';

    public const KNOWLEDGE_LOOKUP = 'Look up a named internal thing — a project, service, codename, decision, convention, runbook, person, event, or concept — in the shared knowledge graph of durable facts and established decisions (not working notes). Returns the wiki body plus a typed 1-hop neighborhood (predicate, peer, confidence). Confidence is a score based on recorded assertions by author; it does not compare sources. Pass history to see observation sources, and skip knowledge_connect when this evidence is already on the link. Names, aliases, persona names, and this agent\'s contextual titles resolve to the same canonical entity id. Internal nouns first, internet second: always try this before any external/web search when an unfamiliar proper noun appears. Look up existing entities before writing so you reuse canonical names rather than creating duplicates. On a miss it says so plainly and suggests external lookup. Ambiguous names are not a miss — they return code ambiguous_reference and do not suggest the internet.';

    public const KNOWLEDGE_SEARCH = 'Fuzzy-search the internal knowledge graph when knowledge_lookup misses or you need broader context — matches canonical names, aliases, summaries, entry state, and this agent\'s contextual titles. Search before writing so you reuse existing entities. Still internal-first: only escalate to external/web search when this returns nothing useful. An exact title match for this agent ranks the canonical person ahead of body-text hits. Other agents\' titles are not searched. Working notes live in files, not here.';

    public const KNOWLEDGE_UPSERT = 'Create or update a canonical knowledge entry the install should know by name — a project, service, decision, convention, runbook, person, event, or concept. Graph only: durable reusable facts, established decisions, and meaningful entities. Not for working notes, plans, checklists, task status, hypotheses, recommendations, drafts, or research reports (those go to write_file, or write_shared if collaborators need them). A recommendation is not a decision. Look up or search first; reuse canonical names and aliases; pass expected_version when updating an entry you already read. Record provenance; never mark verified without verification; keep state concise. Writes apply immediately — no proposal queue or owner-approval step. `entry` is a target reference, not a rename. Pass entry_id to pin the target; expected_version to avoid clobbering.';

    public const KNOWLEDGE_CONNECT = 'Assert or retract a typed link between two internal knowledge entities, and attach the event data that justifies it. Use this for evidenced connections — runs_on, depends_on, involves, owned_by — rather than stuffing names into knowledge_upsert related. Assert only when supported by evidence: co-occurrence in a discussion is not a relationship. Before asserting, look up the link and skip if this same evidence (source) is already recorded on it — replaying a deploy log, ticket, or note already attached does not corroborate the edge. Confidence is a score based on recorded assertions by author; it does not compare sources, so two agents citing the same evidence inflate the score. Unconfirmed possible dependencies belong in a working note, not an asserted edge. Do not create speculative stub entities. Writes apply immediately; there is no owner-approval step. The owner can lock a link permanent from the console. Missing endpoints are not created unless create_missing is true.';

    /**
     * Umbrella-skill bullets interpolated by PluginRepo so dedicated,
     * fleet, and public packages cannot drift from the MCP contract.
     */
    public const SKILL_PRIVATE_FILES = '`list_files` / `read_file` / `write_file` — your private tree. Nobody else can see or touch it. Default home for working notes, plans, checklists, task state, hypotheses, recommendations, drafts, and research reports.';

    public const SKILL_SHARED_FILES = '`list_shared` / `read_shared` / `write_shared` — shared spaces you hold an ACL grant on. Names and paths only — not members or grants. Supporting documents and collaborative work other agents need that is not itself canonical structured knowledge.';

    public const SKILL_KNOWLEDGE = '`knowledge_lookup` / `knowledge_search` / `knowledge_upsert` / `knowledge_connect` — the shared internal knowledge graph of durable facts, established decisions, meaningful entities, and supported relationships. Names, aliases, and this agent\'s contextual titles resolve to the same canonical entity. Check it before any external search. Write only independently supported facts and actually confirmed decisions; keep analysis in files. Typed links need evidence — co-occurrence is not a relationship; skip reasserting a link from evidence already recorded on it. Confidence is a score based on recorded assertions by author. Do not invent a form of address from lookup results — follow your instructions.';

    /**
     * Shared umbrella-skill tool list used by dedicated, fleet, and
     * public packages.
     */
    public static function skillToolList(): string
    {
        return implode("\n", [
            '- `read_instructions` — your layered instructions; read them when you need your standing orders.',
            '- '.self::SKILL_PRIVATE_FILES,
            '- '.self::SKILL_SHARED_FILES,
            '- `list_my_groups` / `list_group_members` — owner groups you belong to, and those groups\' members with a reachability hint (`channel`: `local` for grok-bot, `imppost` for other, `unknown` when unset — use ImpPost).',
            '- '.self::SKILL_KNOWLEDGE,
        ]);
    }
}
