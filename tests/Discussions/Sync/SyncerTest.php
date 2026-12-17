<?php

declare(strict_types=1);

namespace Bithug\Tests\Discussions\Sync;

use Bithug\Discussions\Sync\Action;
use Bithug\Discussions\Sync\Mutations;
use Bithug\Discussions\Sync\Plan;
use Bithug\Discussions\Sync\SyncState;
use Bithug\Discussions\Sync\Syncer;
use PHPUnit\Framework\TestCase;

final class SyncerTest extends TestCase
{
    /**
     * A Mutations double with scripted remote bodies and recorded writes.
     */
    private function mutations(string $remoteBody, array &$writes): Mutations
    {
        return new class($remoteBody, $writes) extends Mutations {
            public function __construct(private string $remote, private array &$writes)
            {
                // Intentionally skip parent constructor: no transport in tests.
            }

            public function nodeBody(string $id): ?string
            {
                return $this->remote;
            }

            public function updateComment(string $id, string $body): string
            {
                $this->writes[] = "update $id";

                return $body;
            }

            public function addComment(string $discussionId, string $body, ?string $replyToId = null): array
            {
                $this->writes[] = "add $discussionId reply=".($replyToId ?? '-');

                return ['id' => 'DC_new', 'body' => $body];
            }
        };
    }

    public function test_applies_edit_when_remote_matches_baseline(): void
    {
        $writes = [];
        $state = new SyncState('D_1', 'o/r', 1, 'up');
        $state->set('DC_1', 'original');            // baseline = original
        $plan = new Plan('D_1', 'o/r', 1, [new Action('update-comment', 'edited', 'DC_1')]);

        $result = (new Syncer($this->mutations('original', $writes)))->push($plan, $state);

        $this->assertSame(['update DC_1'], $writes);
        $this->assertCount(1, $result->applied);
        $this->assertFalse($result->hasConflicts());
        $this->assertFalse($state->changed('DC_1', 'edited')); // baseline advanced
    }

    public function test_refuses_edit_when_remote_moved(): void
    {
        $writes = [];
        $state = new SyncState('D_1', 'o/r', 1, 'up');
        $state->set('DC_1', 'original');
        $plan = new Plan('D_1', 'o/r', 1, [new Action('update-comment', 'edited', 'DC_1')]);

        // Remote now says something else → conflict, no write.
        $result = (new Syncer($this->mutations('remote changed', $writes)))->push($plan, $state);

        $this->assertSame([], $writes);
        $this->assertSame(['edit comment DC_1'], $result->conflicts);
        $this->assertFalse($result->clean());
    }

    public function test_dry_run_reads_but_never_writes(): void
    {
        $writes = [];
        $state = new SyncState('D_1', 'o/r', 1, 'up');
        $state->set('DC_1', 'original');
        $plan = new Plan('D_1', 'o/r', 1, [new Action('update-comment', 'edited', 'DC_1')]);

        $result = (new Syncer($this->mutations('original', $writes)))->push($plan, $state, dryRun: true);

        $this->assertSame([], $writes);
        $this->assertCount(1, $result->applied);
    }

    public function test_creates_reply_and_comment(): void
    {
        $writes = [];
        $state = new SyncState('D_1', 'o/r', 1, 'up');
        $plan = new Plan('D_1', 'o/r', 1, [
            new Action('create-reply', 'a reply', parent: 'DC_1'),
            new Action('create-comment', 'a comment'),
        ]);

        $result = (new Syncer($this->mutations('x', $writes)))->push($plan, $state);

        $this->assertSame(['add D_1 reply=DC_1', 'add D_1 reply=-'], $writes);
        $this->assertCount(2, $result->created);
    }
}
