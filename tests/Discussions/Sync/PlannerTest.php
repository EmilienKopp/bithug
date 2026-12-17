<?php

declare(strict_types=1);

namespace Bithug\Tests\Discussions\Sync;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\Sync\DocFormat;
use Bithug\Discussions\Sync\Planner;
use Bithug\Discussions\Sync\SyncState;
use PHPUnit\Framework\TestCase;

final class PlannerTest extends TestCase
{
    private function discussion(): Discussion
    {
        return Discussion::fromNode([
            'id' => 'D_1', 'number' => 1, 'title' => 'T', 'body' => 'Body.', 'url' => 'u',
            'createdAt' => 'c', 'updatedAt' => 'up', 'viewerDidAuthor' => true,
            'author' => ['login' => 'me'], 'category' => ['name' => ''],
            'comments' => ['totalCount' => 1, 'nodes' => [[
                'id' => 'DC_1', 'author' => ['login' => 'me'], 'createdAt' => 't',
                'body' => 'Comment.', 'isAnswer' => false, 'viewerDidAuthor' => true,
                'replies' => ['totalCount' => 0, 'nodes' => []],
            ]]],
        ]);
    }

    public function test_unedited_file_has_no_actions(): void
    {
        $d = $this->discussion();
        $format = new DocFormat();
        $state = SyncState::fromDiscussion($d, 'o/r');
        $regions = $format->parse($format->render($d, 'o/r'))['regions'];

        $this->assertTrue((new Planner())->plan($regions, $state)->isEmpty());
    }

    public function test_detects_edit_create_comment_and_reply(): void
    {
        $d = $this->discussion();
        $format = new DocFormat();
        $state = SyncState::fromDiscussion($d, 'o/r');
        $md = $format->render($d, 'o/r');

        $md = str_replace('Comment.', 'Comment edited.', $md);
        $md = str_replace(
            "<!--bithug:reply-to parent=DC_1-->\n\n<!--/bithug:reply-to-->",
            "<!--bithug:reply-to parent=DC_1-->\nA reply.\n<!--/bithug:reply-to-->",
            $md,
        );
        $md = str_replace(
            "<!--bithug:new-comment-->\n\n<!--/bithug:new-comment-->",
            "<!--bithug:new-comment-->\nFresh comment.\n<!--/bithug:new-comment-->",
            $md,
        );

        $plan = (new Planner())->plan($format->parse($md)['regions'], $state);
        $kinds = array_map(static fn ($a) => $a->kind, $plan->actions);

        $this->assertContains('update-comment', $kinds);
        $this->assertContains('create-reply', $kinds);
        $this->assertContains('create-comment', $kinds);
        $this->assertSame(3, $plan->count());
    }
}
