<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\Response;
use Webkul\Activity\Models\Activity;

/**
 * Audit records are activities: without this, the generic activity routes would show or change them.
 * Lost reason audits: reading is for global admins only. Writing any protected audit is refused for everyone.
 */
class ProtectAuditActivities
{
    /**
     * @param  string  ...$keys  route parameters or inputs that hold activity ids
     */
    public function handle(Request $request, Closure $next, string ...$keys): Response
    {
        $ids = collect($keys)
            ->flatMap(fn (string $key) => Arr::wrap($request->route($key) ?? $request->input($key)))
            ->filter(fn (mixed $id) => is_scalar($id))
            ->map(fn (mixed $id) => (int) $id)
            ->filter()
            ->all();

        if ($ids && Activity::restrictedAudit()->whereKey($ids)->exists()) {
            abort_unless($request->isMethodSafe() && $request->user('user')?->isGlobalAdmin(), 403);
        }

        // Automatic Sales status records (#770) stay readable in the Sales dossier, but never writable.
        if ($ids && ! $request->isMethodSafe() && Activity::query()->whereKey($ids)->whereIn('additional->audit', Activity::PROTECTED_AUDITS)->exists()) {
            abort(403);
        }

        return $next($request);
    }
}
