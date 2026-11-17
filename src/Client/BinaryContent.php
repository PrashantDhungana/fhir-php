<?php

declare(strict_types=1);

namespace Prashant\Fhir\Client;

final class BinaryContent
{
    public function __construct(
        public readonly string $content,
        public readonly string $contentType,
    ) {}
}
