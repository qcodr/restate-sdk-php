<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Tests\Unit\Server;

use PHPUnit\Framework\TestCase;
use Qcodr\Restate\Sdk\Server\ServerLimits;
use RuntimeException;

/**
 * The amphp host's connection / concurrency / idle ceilings. The defaults are tuned for
 * the Restate runtime (a single trusted peer holding many long-lived, deliberately idle
 * bidi streams from one IP), which is exactly the shape amphp's own defaults reject — so
 * they must stay overridable for anyone exposing the endpoint differently.
 */
final class ServerLimitsTest extends TestCase
{
    public function testDefaultsMatchTheRestateRuntimeWorkload(): void
    {
        $limits = new ServerLimits();

        self::assertSame(100_000, $limits->connectionLimit);
        self::assertSame(100_000, $limits->connectionLimitPerIp);
        self::assertSame(100_000, $limits->concurrencyLimit);
        self::assertSame(3600, $limits->streamIdleTimeoutSeconds);
        self::assertSame(3600, $limits->connectionIdleTimeoutSeconds);
    }

    public function testEveryCeilingIsOverridable(): void
    {
        $limits = new ServerLimits(
            connectionLimit: 500,
            connectionLimitPerIp: 50,
            concurrencyLimit: 200,
            streamIdleTimeoutSeconds: 120,
            connectionIdleTimeoutSeconds: 300,
        );

        self::assertSame(500, $limits->connectionLimit);
        self::assertSame(50, $limits->connectionLimitPerIp);
        self::assertSame(200, $limits->concurrencyLimit);
        self::assertSame(120, $limits->streamIdleTimeoutSeconds);
        self::assertSame(300, $limits->connectionIdleTimeoutSeconds);
    }

    /**
     * @return list<array{0: string, 1: array<string, int>}>
     */
    public static function invalidLimits(): array
    {
        return [
            ['connectionLimit', ['connectionLimit' => 0]],
            ['connectionLimitPerIp', ['connectionLimitPerIp' => -1]],
            ['concurrencyLimit', ['concurrencyLimit' => 0]],
            ['streamIdleTimeoutSeconds', ['streamIdleTimeoutSeconds' => 0]],
            ['connectionIdleTimeoutSeconds', ['connectionIdleTimeoutSeconds' => -5]],
        ];
    }

    /**
     * @param array<string, int> $overrides
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidLimits')]
    public function testRejectsNonPositiveCeilings(string $expectedInMessage, array $overrides): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedInMessage);

        new ServerLimits(...$overrides);
    }
}
