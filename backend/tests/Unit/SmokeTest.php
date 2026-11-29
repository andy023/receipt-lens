<?php

declare(strict_types=1);

namespace ReceiptLens\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SmokeTest extends TestCase
{
    public function testPhpVersionIsSupported(): void
    {
        self::assertTrue(version_compare(PHP_VERSION, '8.3.0', '>='));
    }
}
