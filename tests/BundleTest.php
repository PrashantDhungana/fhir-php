<?php

declare(strict_types=1);

namespace PrashantDhungana\Fhir\Tests;

use PHPUnit\Framework\TestCase;
use PrashantDhungana\Fhir\Bundle;

final class BundleTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $bundle = [
        'resourceType' => 'Bundle',
        'type' => 'searchset',
        'total' => 2,
        'link' => [
            ['relation' => 'self', 'url' => 'https://x/Appointment?_count=1'],
            ['relation' => 'next', 'url' => 'https://x?_getpages=abc'],
        ],
        'entry' => [
            ['resource' => ['resourceType' => 'Appointment', 'id' => 'a1'], 'search' => ['mode' => 'match']],
            ['resource' => ['resourceType' => 'Patient', 'id' => 'p1'], 'search' => ['mode' => 'include']],
            ['resource' => ['resourceType' => 'Appointment', 'id' => 'a2']],
            'not-an-entry',
            ['fullUrl' => 'no resource'],
        ],
    ];

    public function test_resources_filtered_by_type(): void
    {
        $this->assertSame(['a1', 'a2'], array_column(Bundle::resources($this->bundle, 'Appointment'), 'id'));
        $this->assertCount(3, Bundle::resources($this->bundle));
    }

    public function test_matches_and_included(): void
    {
        $this->assertSame(['a1', 'a2'], array_column(Bundle::matches($this->bundle), 'id'));
        $this->assertSame(['p1'], array_column(Bundle::included($this->bundle), 'id'));
    }

    public function test_links_and_total(): void
    {
        $this->assertSame('https://x?_getpages=abc', Bundle::nextUrl($this->bundle));
        $this->assertSame('https://x/Appointment?_count=1', Bundle::link($this->bundle, 'self'));
        $this->assertNull(Bundle::link($this->bundle, 'previous'));
        $this->assertSame(2, Bundle::total($this->bundle));
        $this->assertNull(Bundle::total([]));
        $this->assertSame([], Bundle::entries(['entry' => 'oops']));
    }
}
