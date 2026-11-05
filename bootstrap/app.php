<?php
// bootstrap/app.php

declare(strict_types=1);

use App\Exceptions\Domain\DomainException;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\EnsureUserHasRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeadersMiddleware::class);
        $middleware->alias([ 'role' => EnsureUserHasRole::class,]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(static fn(Request $request): bool => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(static function (DomainException $e, Request $request): Response {
            return response()->json([
                'error' => [
                    'code' => $e->errorCode(),
                    'message' => $e->getMessage(),
                    'details' => $e->details(),
                ],
                'meta' => [
                    'request_id' => $request->header('X-Request-Id'),
                ],
            ], $e->httpStatus());
        });

        $exceptions->render(static function (ValidationException $e, Request $request): Response {
            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'The given data was invalid.',
                    'details' => $e->errors(),
                ],
                'meta' => [
                    'request_id' => $request->header('X-Request-Id'),
                ],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        });

        $exceptions->render(static function (AuthenticationException $e, Request $request): Response {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => 'Authentication is required to access this resource.',
                    'details' => [],
                ],
                'meta' => [
                    'request_id' => $request->header('X-Request-Id'),
                ],
            ], Response::HTTP_UNAUTHORIZED);
        });

        $exceptions->render(static function (AuthorizationException $e, Request $request): Response {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'You are not authorized to perform this action.',
                    'details' => [],
                ],
                'meta' => [
                    'request_id' => $request->header('X-Request-Id'),
                ],
            ], Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(static function (HttpExceptionInterface $e, Request $request): Response {
            return response()->json([
                'error' => [
                    'code' => 'HTTP_ERROR',
                    'message' => $e->getMessage() !== '' ? $e->getMessage() : 'Request could not be processed.',
                    'details' => [],
                ],
                'meta' => [
                    'request_id' => $request->header('X-Request-Id'),
                ],
            ], $e->getStatusCode());
        });
    })->create();
