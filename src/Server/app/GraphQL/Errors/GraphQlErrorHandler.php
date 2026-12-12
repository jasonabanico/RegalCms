<?php

namespace App\GraphQL\Errors;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Ledger\LedgerValidationException;
use App\Ledger\UnknownLedgerKindException;
use App\Search\SearchSchemaException;
use Closure;
use GraphQL\Error\Error;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Nuwave\Lighthouse\Exceptions\AuthenticationException as LighthouseAuthenticationException;
use Nuwave\Lighthouse\Exceptions\ValidationException as LighthouseValidationException;
use Nuwave\Lighthouse\Execution\ErrorHandler;
use Throwable;

/**
 * Turns exceptions into structured GraphQL errors with an extensions.code, as GraphQlErrorFilter
 * did in RedGraniteCms: NOT_FOUND, VALIDATION_ERROR, INVALID_ARGUMENT, AUTH_NOT_AUTHENTICATED,
 * and INTERNAL_ERROR for anything unexpected (its details are logged, not returned).
 */
final class GraphQlErrorHandler implements ErrorHandler
{
    public function __invoke(?Error $error, Closure $next): ?array
    {
        if ($error === null) {
            return $next(null);
        }

        $e = $error->getPrevious();
        if ($e === null) {
            return $next($error); // a GraphQL syntax or schema error: already client safe
        }

        [$message, $extensions] = match (true) {
            $e instanceof NotFoundException => [$e->getMessage(), ['code' => 'NOT_FOUND', 'entityType' => $e->entityType, 'entityId' => $e->entityId]],
            $e instanceof ValidationException => [$e->getMessage(), ['code' => 'VALIDATION_ERROR', ...$e->errors]],
            $e instanceof LighthouseValidationException => [$e->getMessage(), ['code' => 'VALIDATION_ERROR', ...$e->validator->errors()->messages()]],
            $e instanceof LedgerValidationException => [$e->getMessage(), ['code' => 'VALIDATION_ERROR', 'problems' => $e->problems]],
            $e instanceof UnknownLedgerKindException => [$e->getMessage(), ['code' => 'INVALID_ARGUMENT', 'parameterName' => 'kind']],
            $e instanceof SearchSchemaException => [$e->getMessage(), ['code' => 'INVALID_ARGUMENT']],
            $e instanceof InvalidArgumentException => [$e->getMessage(), ['code' => 'INVALID_ARGUMENT', 'parameterName' => self::parameterName($e->getMessage())]],
            $e instanceof AuthenticationException, $e instanceof LighthouseAuthenticationException => ['The current user is not authorized to access this resource.', ['code' => 'AUTH_NOT_AUTHENTICATED']],
            default => self::unexpected($e),
        };

        return $next(new Error(
            $message,
            $error->getNodes(),
            $error->getSource(),
            $error->getPositions(),
            $error->getPath(),
            null,
            $extensions,
        ));
    }

    private static function parameterName(string $message): ?string
    {
        return preg_match("/\(Parameter '([^']+)'\)/", $message, $m) ? $m[1] : null;
    }

    /** @return array{0:string, 1:array} */
    private static function unexpected(Throwable $e): array
    {
        Log::error('Unexpected error occurred: '.$e->getMessage(), ['exception' => $e]);

        return ['An unexpected error occurred. Please try again later.', ['code' => 'INTERNAL_ERROR']];
    }
}
