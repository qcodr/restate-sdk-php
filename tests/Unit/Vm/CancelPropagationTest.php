<?php

declare(strict_types=1);

namespace Qcodr\Restate\Sdk\Tests\Unit\Vm;

use PHPUnit\Framework\TestCase;
use Qcodr\Restate\Sdk\Error\CancelledException;
use Qcodr\Restate\Sdk\Protocol\MessageCodec;
use Qcodr\Restate\Sdk\Protocol\MessageType;
use Qcodr\Restate\Sdk\Protocol\Protobuf\Reader;
use Qcodr\Restate\Sdk\Protocol\ServiceProtocolVersion;
use Qcodr\Restate\Sdk\Tests\Support\JournalBuilder;
use Qcodr\Restate\Sdk\Vm\StateMachine;

/**
 * Covers implicit cancellation: when the handler is cancelled, the VM propagates the
 * built-in CANCEL signal to the child invocations it is still waiting on — and only
 * to those. A call whose result completion already landed is finished, so cancelling
 * it is pure journal noise that would grow with the invocation's length rather than
 * with the number of in-flight children.
 */
final class CancelPropagationTest extends TestCase
{
    public function testCancelPropagatesOnlyToCallsStillInFlight(): void
    {
        // Two calls issued; both callee invocation ids are known, but only the first
        // call has produced a result. Then the cancel arrives.
        $vm = $this->replay(
            (new JournalBuilder())
                ->input('1')
                ->command(MessageType::CallCommand)
                ->command(MessageType::CallCommand)
                ->invocationIdCompletion(1, 'inv-A')
                ->invocationIdCompletion(3, 'inv-B')
                ->callCompletion(2, '"a-done"')
                ->cancelSignal(),
        );

        [$invocationIdA, $resultA] = $vm->sysCall('Svc', 'handler', '', '');
        [$invocationIdB, $resultB] = $vm->sysCall('Svc', 'handler', '', '');

        self::assertSame([1, 2], [$invocationIdA, $resultA]);
        self::assertSame([3, 4], [$invocationIdB, $resultB]);

        $this->expectCancellation(fn (): mixed => $vm->awaitCompletion($resultB));

        self::assertSame(
            ['inv-B'],
            $this->cancelTargets($vm),
            'only the callee whose result is still outstanding is cancelled',
        );
    }

    public function testCancelPropagatesToNoOneWhenEveryCallHasCompleted(): void
    {
        $vm = $this->replay(
            (new JournalBuilder())
                ->input('1')
                ->command(MessageType::CallCommand)
                ->command(MessageType::SleepCommand)
                ->invocationIdCompletion(1, 'inv-A')
                ->callCompletion(2, '"a-done"')
                ->cancelSignal(),
        );

        $vm->sysCall('Svc', 'handler', '', '');
        $timer = $vm->sysSleep(1000);

        // The handler is blocked on a timer, not on a child: nothing to tear down.
        $this->expectCancellation(fn (): mixed => $vm->awaitCompletion($timer));

        self::assertSame([], $this->cancelTargets($vm));
    }

    public function testCancelSkipsCalleesWhoseInvocationIdIsNotKnownYet(): void
    {
        $vm = $this->replay(
            (new JournalBuilder())
                ->input('1')
                ->command(MessageType::CallCommand)
                ->cancelSignal(),
        );

        [, $result] = $vm->sysCall('Svc', 'handler', '', '');

        $this->expectCancellation(fn (): mixed => $vm->awaitCompletion($result));

        self::assertSame(
            [],
            $this->cancelTargets($vm),
            'without the invocation id there is no address to send the cancel to',
        );
    }

    private function replay(JournalBuilder $builder): StateMachine
    {
        $vm = new StateMachine(ServiceProtocolVersion::V7);
        $vm->notifyInput($builder->build());
        $vm->notifyInputClosed();
        $vm->sysInput();

        return $vm;
    }

    /**
     * @param callable(): mixed $action
     */
    private function expectCancellation(callable $action): void
    {
        try {
            $action();
            self::fail('a pending cancel must raise a CancelledException');
        } catch (CancelledException) {
            // expected
        }
    }

    /**
     * The target invocation ids of every SendSignalCommand the VM emitted, in order.
     *
     * @return list<string>
     */
    private function cancelTargets(StateMachine $vm): array
    {
        $targets = [];
        foreach (MessageCodec::decodeAll($vm->takeOutput()) as $frame) {
            if ($frame->type() !== MessageType::SendSignalCommand) {
                continue;
            }
            $reader = new Reader($frame->payload);
            while (!$reader->atEnd()) {
                [$field, $wire] = $reader->readTag();
                if ($field === 1) {
                    $targets[] = $reader->readLengthDelimited();
                } else {
                    $reader->skip($wire);
                }
            }
        }

        return $targets;
    }
}
