<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Server;

use RuntimeException;

/**
 * Connection, concurrency and idle ceilings for {@see AmpStreamingServer}.
 *
 * The defaults are deliberately far above amphp's own (1000 connections, 10 per IP,
 * 1000 concurrent, 15 s stream / 60 s connection idle), because the Restate runtime is a
 * single trusted peer that opens one long-lived bidi connection per in-flight invocation,
 * all from the same IP, and legitimately keeps that stream open and idle while the handler
 * is parked awaiting a completion, a signal, or a cancel the runtime may deliver much
 * later. The runtime never half-closes the request (so amphp never `suspend()`s the stream
 * timer) and its HTTP/2 keep-alive PINGs only refresh the connection timer: at amphp's
 * 15 s the driver would `releaseStream(..., "Closing stream due to inactivity")`, making
 * the body read throw mid-invocation and silently dropping a pending cancel. At ~10
 * connections per IP the runtime is denied new connections ("too many existing
 * connections"), surfacing as broken-pipe / unexpected-frame errors under load.
 *
 * Those defaults suit an endpoint reachable only by the runtime. They are NOT a general
 * hardening posture: with a per-IP ceiling this high, an endpoint exposed beyond the
 * runtime — especially one built without
 * {@see \Qcodr\Restate\Sdk\Endpoint\EndpointBuilder::identityKey} — can be held at many
 * idle connections for an hour each. Pass tightened values in that case; a dead peer is
 * still detected immediately by the socket closing.
 *
 * Every ceiling is validated to be positive: amphp's own signatures require `int<1, max>`,
 * and a zero or negative ceiling would silently mean "accept nothing". The constructor
 * takes plain ints so values may come from configuration or the environment, and fails
 * fast naming the offending field.
 */
final class ServerLimits
{
    /** @var int<1, max> */
    public readonly int $connectionLimit;

    /** @var int<1, max> */
    public readonly int $connectionLimitPerIp;

    /** @var int<1, max> */
    public readonly int $concurrencyLimit;

    /** @var int<1, max> */
    public readonly int $streamIdleTimeoutSeconds;

    /** @var int<1, max> */
    public readonly int $connectionIdleTimeoutSeconds;

    public function __construct(
        int $connectionLimit = 100_000,
        int $connectionLimitPerIp = 100_000,
        int $concurrencyLimit = 100_000,
        int $streamIdleTimeoutSeconds = 3600,
        int $connectionIdleTimeoutSeconds = 3600,
    ) {
        $this->connectionLimit = self::positive('connectionLimit', $connectionLimit);
        $this->connectionLimitPerIp = self::positive('connectionLimitPerIp', $connectionLimitPerIp);
        $this->concurrencyLimit = self::positive('concurrencyLimit', $concurrencyLimit);
        $this->streamIdleTimeoutSeconds = self::positive('streamIdleTimeoutSeconds', $streamIdleTimeoutSeconds);
        $this->connectionIdleTimeoutSeconds = self::positive(
            'connectionIdleTimeoutSeconds',
            $connectionIdleTimeoutSeconds,
        );
    }

    /**
     * @return int<1, max>
     */
    private static function positive(string $name, int $value): int
    {
        if ($value < 1) {
            throw new RuntimeException("ServerLimits::\${$name} must be positive, got {$value}");
        }

        return $value;
    }
}
