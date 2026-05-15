<?php

namespace App\Services\Tracing;

use OpenTelemetry\API\Trace\TracerProviderInterface;
use OpenTelemetry\API\Trace\TracerInterface;
use OpenTelemetry\API\Trace\SpanInterface;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\Context\Context;
use OpenTelemetry\SDK\Trace\TracerProviderFactory;
use OpenTelemetry\SDK\Resource\ResourceInfoFactory;
use OpenTelemetry\SemConv\ResourceAttributes;
use OpenTelemetry\SemConv\TraceAttributes;

class JaegerService
{
    private TracerInterface $tracer;
    private array $spans = [];

    public function __construct()
    {
        $this->initializeTracer();
    }

    private function initializeTracer(): void
    {
        $resource = ResourceInfoFactory::defaultResource()
            ->merge(ResourceInfoFactory::emptyResource()->setAttributes([
                ResourceAttributes::SERVICE_NAME => 'laravel-api',
                ResourceAttributes::SERVICE_VERSION => '1.0.0',
                ResourceAttributes::SERVICE_NAMESPACE => 'production',
                ResourceAttributes::DEPLOYMENT_ENVIRONMENT => config('app.env'),
            ]));

        $this->tracer = (new TracerProviderFactory())->create($resource);
    }

    public function startSpan(string $name, array $attributes = [], ?SpanInterface $parentSpan = null): SpanInterface
    {
        $spanBuilder = $this->tracer->spanBuilder($name)
            ->setSpanKind(SpanKind::KIND_SERVER)
            ->setStartTimestamp((int) (microtime(true) * 1000000000));

        if ($parentSpan) {
            $spanBuilder->setParent($parentSpan->getContext());
        }

        foreach ($attributes as $key => $value) {
            $spanBuilder->setAttribute($key, $value);
        }

        $span = $spanBuilder->startSpan();
        $this->spans[] = $span;

        return $span;
    }

    public function finishSpan(SpanInterface $span, array $attributes = []): void
    {
        foreach ($attributes as $key => $value) {
            $span->setAttribute($key, $value);
        }

        $span->setEndTimestamp((int) (microtime(true) * 1000000000));
        $span->end();
    }

    public function traceHttpRequest(string $method, string $url, array $headers = []): SpanInterface
    {
        return $this->startSpan('http.request', [
            TraceAttributes::HTTP_METHOD => $method,
            TraceAttributes::HTTP_URL => $url,
            TraceAttributes::HTTP_SCHEME => parse_url($url, PHP_URL_SCHEME),
            TraceAttributes::HTTP_TARGET => parse_url($url, PHP_URL_PATH),
            TraceAttributes::HTTP_HOST => parse_url($url, PHP_URL_HOST),
            TraceAttributes::HTTP_USER_AGENT => $headers['user-agent'] ?? 'unknown',
        ]);
    }

    public function traceDatabaseQuery(string $query, array $params = []): SpanInterface
    {
        return $this->startSpan('database.query', [
            'db.system' => 'mysql',
            'db.statement' => $this->sanitizeQuery($query),
            'db.operation' => $this->extractOperation($query),
        ]);
    }

    public function traceCacheOperation(string $operation, string $key): SpanInterface
    {
        return $this->startSpan('cache.operation', [
            'cache.system' => 'redis',
            'cache.operation' => $operation,
            'cache.key' => $key,
        ]);
    }

    public function traceExternalService(string $serviceName, string $endpoint, string $method = 'GET'): SpanInterface
    {
        return $this->startSpan('external.service', [
            'service.name' => $serviceName,
            'http.method' => $method,
            'http.url' => $endpoint,
            'span.kind' => SpanKind::KIND_CLIENT,
        ]);
    }

    public function traceFunctionExecution(string $functionName, array $args = []): SpanInterface
    {
        return $this->startSpan('function.execution', [
            'function.name' => $functionName,
            'function.args.count' => count($args),
        ]);
    }

    public function traceQueueJob(string $jobName, array $payload = []): SpanInterface
    {
        return $this->startSpan('queue.job', [
            'messaging.system' => 'redis',
            'messaging.destination' => 'default',
            'messaging.message_id' => uniqid(),
            'job.name' => $jobName,
            'job.payload_size' => strlen(json_encode($payload)),
        ]);
    }

    public function addEvent(SpanInterface $span, string $eventName, array $attributes = []): void
    {
        $span->addEvent($eventName, $attributes, (int) (microtime(true) * 1000000000));
    }

    public function recordException(SpanInterface $span, \Throwable $exception): void
    {
        $span->recordException($exception, [
            'exception.type' => get_class($exception),
            'exception.message' => $exception->getMessage(),
            'exception.stacktrace' => $exception->getTraceAsString(),
        ]);
    }

    public function setAttributes(SpanInterface $span, array $attributes): void
    {
        foreach ($attributes as $key => $value) {
            $span->setAttribute($key, $value);
        }
    }

    public function getTraceContext(SpanInterface $span): array
    {
        $context = $span->getContext();
        return [
            'trace_id' => $context->getTraceId(),
            'span_id' => $context->getSpanId(),
            'trace_flags' => $context->getTraceFlags(),
        ];
    }

    public function injectHeaders(array &$headers, SpanInterface $span): void
    {
        $context = $span->getContext();
        $headers['traceparent'] = sprintf(
            '00-%s-%s-%02x',
            $context->getTraceId(),
            $context->getSpanId(),
            $context->getTraceFlags()
        );
    }

    public function extractSpanFromHeaders(array $headers): ?Context
    {
        if (!isset($headers['traceparent'])) {
            return null;
        }

        $traceparent = $headers['traceparent'];
        $parts = explode('-', $traceparent);

        if (count($parts) < 4) {
            return null;
        }

        // This would normally use OpenTelemetry's propagator
        // For simplicity, we'll return null here
        return null;
    }

    private function sanitizeQuery(string $query): string
    {
        // Remove sensitive data from SQL queries
        $query = preg_replace('/(\'[^\']*\')/', "'***'", $query);
        $query = preg_replace('/(\"[^\"]*\")/', '"***"', $query);
        return substr($query, 0, 1000); // Limit length
    }

    private function extractOperation(string $query): string
    {
        $query = trim(strtoupper($query));
        
        if (str_starts_with($query, 'SELECT')) return 'SELECT';
        if (str_starts_with($query, 'INSERT')) return 'INSERT';
        if (str_starts_with($query, 'UPDATE')) return 'UPDATE';
        if (str_starts_with($query, 'DELETE')) return 'DELETE';
        if (str_starts_with($query, 'CREATE')) return 'CREATE';
        if (str_starts_with($query, 'DROP')) return 'DROP';
        if (str_starts_with($query, 'ALTER')) return 'ALTER';
        
        return 'UNKNOWN';
    }

    public function getActiveSpans(): array
    {
        return $this->spans;
    }

    public function flush(): void
    {
        // Force flush all spans
        foreach ($this->spans as $span) {
            if (!$span->hasEnded()) {
                $span->end();
            }
        }
        $this->spans = [];
    }
}
