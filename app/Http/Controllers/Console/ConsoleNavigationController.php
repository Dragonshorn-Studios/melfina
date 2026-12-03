<?php

namespace App\Http\Controllers\Console;

use App\Http\Controllers\Controller;
use App\Support\ConsoleNavigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ConsoleNavigationController extends Controller
{
    /**
     * Star/unstar one console entity, then return to the page whose
     * sidebar the owner clicked. Entity type stays in the path so the
     * action works uniformly for agents, knowledge, spaces, and groups.
     */
    public function toggleStar(Request $request, string $type, int $id, ConsoleNavigation $navigation): RedirectResponse
    {
        $class = ConsoleNavigation::modelClass($type);
        abort_if($class === null, 404);

        $model = $class::query()->findOrFail($id);
        $navigation->toggleStar($request->user(), $model);

        return redirect()->back();
    }
}
