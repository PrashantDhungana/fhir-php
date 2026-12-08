<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Exception;

/**
 * The FHIR server answered with a non-2xx status.
 *
 * When the server sent an OperationOutcome it is available on {@see $operationOutcome}.
 * The message only contains the method, the path (never the query string, which can hold
 * search values such as names or emails) and the status, plus the first issue's
 * diagnostics when present.
 */
class RequestException extends FhirException
{
    /**
     * @param  array<string, mixed>|null  $operationOutcome
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly int $statusCode,
        public readonly ?array $operationOutcome = null,
        public readonly string $responseBody = '',
    ) {
        $message = sprintf('FHIR %s %s failed with HTTP %d', $method, $path, $statusCode);

        $diagnostics = $this->firstIssueText();
        if ($diagnostics !== null) {
            $truncated = function_exists('mb_substr')
                ? mb_substr($diagnostics, 0, 300)
                : substr($diagnostics, 0, 300);
            $message .= ': '.$truncated;
        }

        parent::__construct($message, $statusCode);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function issues(): array
    {
        $issues = $this->operationOutcome['issue'] ?? [];

        return is_array($issues) ? array_values(array_filter($issues, 'is_array')) : [];
    }

    private function firstIssueText(): ?string
    {
        $issue = $this->issues()[0] ?? null;
        if ($issue === null) {
            return null;
        }

        $text = $issue['diagnostics'] ?? $issue['details']['text'] ?? null;

        return is_string($text) && $text !== '' ? $text : null;
    }
}
