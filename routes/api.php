<?php

use App\Http\Controllers\Api\KnowledgeApiController;
use Illuminate\Support\Facades\Route;

// `routes/api.php` is mounted by bootstrap/app.php with the `api` prefix
// already applied, so this group only adds the version segment: the
// public path is /api/v1/knowledge/... — do not repeat the `api` prefix.
//
// The `web` group keeps the session that `auth` reads, which also means the
// group runs under CSRF verification. `schema` answers 503 while migrations
// are pending instead of failing on a missing table.
Route::middleware(['web', 'auth', 'owner', 'schema', 'throttle:60,1'])->prefix('v1/knowledge')->group(function () {
    // Graph operations
    Route::get('/graph', [KnowledgeApiController::class, 'graph'])->name('api.knowledge.graph');

    // Entry operations
    Route::get('/entries', [KnowledgeApiController::class, 'search'])->name('api.knowledge.entries.search');
    Route::post('/entries', [KnowledgeApiController::class, 'storeEntry'])->name('api.knowledge.entries.store');
    Route::delete('/entries/{entry}', [KnowledgeApiController::class, 'deleteEntry'])->name('api.knowledge.entries.destroy');

    // Link operations
    Route::post('/links', [KnowledgeApiController::class, 'storeLink'])->name('api.knowledge.links.store');
    Route::put('/links/{link}', [KnowledgeApiController::class, 'updateLink'])->name('api.knowledge.links.update');
    Route::post('/links/{link}/confirm', [KnowledgeApiController::class, 'confirmLink'])->name('api.knowledge.links.confirm');
    Route::post('/links/{link}/permanent', [KnowledgeApiController::class, 'permanentLink'])->name('api.knowledge.links.permanent');
    Route::post('/links/{link}/retract', [KnowledgeApiController::class, 'retractLink'])->name('api.knowledge.links.retract');
});
