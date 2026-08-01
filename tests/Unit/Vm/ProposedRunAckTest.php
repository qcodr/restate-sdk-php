<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Tests\Unit\Vm;

use PHPUnit\Framework\TestCase;
use Qcodr\Restate\Sdk\Protocol\ServiceProtocolVersion;
use Qcodr\Restate\Sdk\Tests\Support\JournalBuilder;
use Qcodr\Restate\Sdk\Vm\StateMachine;

/**
 * Over streaming the runtime confirms a proposed `ctx.run` result with a lightweight
 * ack instead of echoing the value, so the VM stashes the proposal and promotes it on
 * the ack. These cover both halves of that handshake, including that the stash does not
 * outlive the invocation.
 */
final class ProposedRunAckTest extends TestCase
{
    public function testAckPromotesTheProposedResultIntoTheCompletionTable(): void
    {
        $vm = $this->replay();
        $completionId = $vm->sysRun('step');
        $vm->proposeRunCompletionSuccess($completionId, '"done"');

        self::assertFalse($vm->isCompletionReady($completionId), 'not resolved until the runtime acks');

        $vm->notifyInput((new JournalBuilder())->proposeRunCompletionAck($completionId)->frames());

        self::assertTrue($vm->isCompletionReady($completionId));
        self::assertSame('"done"', $vm->peekCompletion($completionId)->value);
    }

    public function testAnAckArrivingAfterTheInvocationEndedResolvesNothing(): void
    {
        $vm = $this->replay();
        $completionId = $vm->sysRun('step');
        $vm->proposeRunCompletionSuccess($completionId, '"done"');

        $vm->sysWriteOutputSuccess('"result"');
        $vm->sysEnd();

        $vm->notifyInput((new JournalBuilder())->proposeRunCompletionAck($completionId)->frames());

        self::assertFalse(
            $vm->isCompletionReady($completionId),
            'the proposal stash is released when the invocation ends',
        );
    }

    private function replay(): StateMachine
    {
        $vm = new StateMachine(ServiceProtocolVersion::V7);
        $vm->notifyInput((new JournalBuilder())->input('1')->build());
        $vm->sysInput();

        return $vm;
    }
}
