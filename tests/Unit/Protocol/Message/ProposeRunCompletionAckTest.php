<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Tests\Unit\Protocol\Message;

use PHPUnit\Framework\TestCase;
use Qcodr\Restate\Sdk\Protocol\Message\ProposeRunCompletionAck;
use Qcodr\Restate\Sdk\Protocol\Protobuf\Writer;

/**
 * The run-completion ack is its own message type, not a notification: it carries only
 * the completion id being confirmed. Decoding it with a dedicated decoder (rather than
 * reusing {@see \Qcodr\Restate\Sdk\Protocol\Message\Notification::decode}) keeps the
 * two wire formats from being silently coupled through a shared field number.
 */
final class ProposeRunCompletionAckTest extends TestCase
{
    public function testDecodesTheAckedCompletionId(): void
    {
        $bytes = (new Writer())->writeUint32Present(1, 7)->toString();

        self::assertSame(7, ProposeRunCompletionAck::decode($bytes)->completionId);
    }

    public function testReportsAMissingCompletionIdAsNull(): void
    {
        self::assertNull(ProposeRunCompletionAck::decode('')->completionId);
    }

    public function testSkipsFieldsItDoesNotKnow(): void
    {
        $bytes = (new Writer())
            ->writeUint32Present(1, 3)
            ->writeString(9, 'a field added by a later protocol version')
            ->toString();

        self::assertSame(3, ProposeRunCompletionAck::decode($bytes)->completionId);
    }
}
