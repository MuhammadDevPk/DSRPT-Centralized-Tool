<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\AppException;
use App\Exceptions\DomainRuleException;
use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Responses\ViewRenderer;
use App\Support\Escaper;
use App\Support\StructuredLogger;
use Override;
use Throwable;

final readonly class ErrorHandlerMiddleware implements MiddlewareInterface
{
    public function __construct(
        private StructuredLogger $logger,
        private ViewRenderer $views,
    ) {
    }

    #[Override]
    public function handle(Request $request, callable $next): Response
    {
        try {
            return $next($request);
        } catch (AppException $e) {
            $this->logAppException($request, $e);
            return $this->formatErrorResponse($request, $e);
        } catch (Throwable $e) {
            $internal = new DomainRuleException('An unexpected error occurred.', 500, 'INTERNAL_ERROR');
            $this->logUnhandledException($request, $e);
            return $this->formatErrorResponse($request, $internal);
        }
    }

    private function logAppException(Request $request, AppException $exception): void
    {
        $this->safeLog('warning', 'http.app_exception', $exception->publicMessage(), [
            'request_id' => $request->attributeString('request_id', 'unknown'),
            'status' => $exception->httpStatus(),
            'error_code' => $exception->errorCode(),
            'method' => $request->method,
            'path' => $request->path,
        ]);
    }

    private function logUnhandledException(Request $request, Throwable $exception): void
    {
        $this->safeLog('error', 'http.unhandled_exception', $exception::class, [
            'request_id' => $request->attributeString('request_id', 'unknown'),
            'status' => 500,
            'error_code' => 'INTERNAL_ERROR',
            'method' => $request->method,
            'path' => $request->path,
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function safeLog(string $level, string $event, string $message, array $context): void
    {
        try {
            $this->logger->log($level, $event, $message, $context);
        } catch (Throwable) {
            // Never let logging failures suppress the HTTP error response or security headers.
        }
    }

    private function formatErrorResponse(Request $request, AppException $exception): Response
    {
        $requestId = $request->attributeString('request_id', 'unknown');
        $response = $request->expectsJson()
            ? $this->buildJsonError($exception, $requestId)
            : Response::html(
                $this->renderHtmlError($exception->httpStatus(), $exception->publicMessage(), $requestId),
                $exception->httpStatus(),
            );

        $response = $response->withHeaders($exception->headers());

        return $request->method === 'HEAD' ? $response->withoutBody() : $response;
    }

    private function buildJsonError(AppException $exception, string $requestId): Response
    {
        $payload = [
            'code' => $exception->errorCode(),
            'message' => $exception->publicMessage(),
            'request_id' => $requestId,
        ];
        if ($exception->errors() !== []) {
            $payload['errors'] = $exception->errors();
        }

        return Response::json(['error' => $payload], $exception->httpStatus());
    }

    private function renderHtmlError(int $status, string $message, string $requestId): string
    {
        if ($this->views->exists('pages/error')) {
            try {
                return $this->views->render('pages/error', [
                    'status' => $status,
                    'message' => $message,
                    'request_id' => $requestId,
                ]);
            } catch (Throwable) {
                // Fall back to safe static HTML when the custom error template fails.
            }
        }

        return sprintf(
            '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Error %d</title></head>'
            . '<body><main><h1>Error %d</h1><p>%s</p><p>Request ID: <code>%s</code></p></main></body></html>',
            $status,
            $status,
            Escaper::html($message),
            Escaper::html($requestId),
        );
    }
}
