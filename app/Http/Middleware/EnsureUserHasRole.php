<?php
// app/Http/Middleware/EnsureUserHasRole.php
// Register alias 'role' => EnsureUserHasRole::class in bootstrap/app.php -> withMiddleware()

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || $user->isSuspended() || ! in_array($user->role->value, $allowedRoles, true)) {
            throw new AuthorizationException('Insufficient role permissions.');
        }

        return $next($request);
    }
}
