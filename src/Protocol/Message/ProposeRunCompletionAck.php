<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Protocol\Message;

use Qcodr\Restate\Sdk\Protocol\Protobuf\Reader;

/**
 * `ProposeRunCompletionAckMessage` (0x0007, service protocol V7): the runtime's
 * confirmation that a `ProposeRunCompletion` was durably stored.
 *
 * Over bidirectional streaming the runtime acks a proposal with this control frame
 * instead of echoing the value back as a notification, so the SDK promotes the result it
 * stashed at propose time (see {@see \Qcodr\Restate\Sdk\Vm\StateMachine}). It is its own
 * message type, not a notification: `completion_id` (field 1) is all it carries.
 */
final class ProposeRunCompletionAck
{
    public function __construct(public readonly ?int $completionId)
    {
    }

    public static function decode(string $bytes): self
    {
        $reader = new Reader($bytes);
        $completionId = null;
        while (!$reader->atEnd()) {
            [$field, $wire] = $reader->readTag();
            if ($field === 1) {
                $completionId = $reader->readVarint();
            } else {
                $reader->skip($wire);
            }
        }

        return new self($completionId);
    }
}
