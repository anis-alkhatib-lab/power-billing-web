<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WorkspaceLock
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $lock = @fopen(config('billing.workspace_lock'), 'c');
        abort_if($lock === false, 503);
        $exclusive = ! config('billing.demo') && $request->routeIs('backups.restore');
        try {
            abort_unless(flock($lock, ($exclusive ? LOCK_EX : LOCK_SH) | LOCK_NB), 503, __('ui.The workspace is busy with a restore. Try again shortly.'));

            return $next($request);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
