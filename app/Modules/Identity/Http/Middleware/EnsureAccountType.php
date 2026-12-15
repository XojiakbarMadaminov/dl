<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Identity\Enums\AccountType;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string $type): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->account_type !== AccountType::from($type)) {
            throw new ApiException(
                message: 'Your account type cannot access this resource.',
                errorCode: 'ACCOUNT_TYPE_MISMATCH',
                statusCode: 403,
            );
        }

        return $next($request);
    }
}
