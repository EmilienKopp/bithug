<?php

declare(strict_types=1);

namespace Bithug\Tests\Discussions\Sync;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\Sync\DocFormat;
use Bithug\Discussions\Sync\Region;
use PHPUnit\Framework\TestCase;

final class DocFormatTest extends TestCase
{
    private function discussion(): Discussion
    {
        return Discussion::fromNode([
            'id' => 'D_1', 'number' => 5137, 'title' => 'ADR draft',
            'body' => "My body.\n\nSecond paragraph.", 'url' => 'https://x/5137',
            'createdAt' => 'c', 'updatedAt' => 'up', 'viewerDidAuthor' => true,
            'author' => ['login' => 'me'], 'category' => ['name' => 'Decisions'],
            'comments' => ['totalCount' => 2, 'nodes' => [
                [
                    'id' => 'DC_mine', 'author' => ['login' => 'me'], 'createdAt' => 't1',
                    'body' => 'Mine to edit.', 'isAnswer' => false, 'viewerDidAuthor' => true,
                    'replies' => ['totalCount' => 1, 'nodes' => [
                        ['id' => 'DR_other', 'author' => ['login' => 'bob'], 'createdAt' => 't2', 'body' => 'bob reply', 'viewerDidAuthor' => false],
                    ]],
                ],
                [
                    'id' => 'DC_other', 'author' => ['login' => 'alice'], 'createdAt' => 't3',
                    'body' => 'Alice comment.', 'isAnswer' => false, 'viewerDidAuthor' => false,
                    'replies' => ['totalCount' => 0, 'nodes' => []],
                ],
            ]],
        ]);
    }

    public function test_only_your_content_is_anchored(): void
    {
        $md = (new DocFormat())->render($this->discussion(), 'o/r');

        $this->assertStringContainsString('<!--bithug:body id=D_1-->', $md);
        $this->assertStringContainsString('<!--bithug:comment id=DC_mine-->', $md);
        // Others' comments are context, never anchored for editing.
        $this->assertStringNotContainsString('id=DC_other', $md);
        $this->assertStringContainsString('Alice comment.', $md);
        // Create-slots exist per-thread and once globally.
        $this->assertStringContainsString('<!--bithug:reply-to parent=DC_mine-->', $md);
        $this->assertStringContainsString('<!--bithug:new-comment-->', $md);
    }

    public function test_round_trips_editable_regions(): void
    {
        $format = new DocFormat();
        $parsed = $format->parse($format->render($this->discussion(), 'o/r'));

        $this->assertSame('D_1', $parsed['meta']['discussion']);
        $this->assertSame('o/r', $parsed['meta']['repo']);

        $byId = [];
        foreach ($parsed['regions'] as $r) {
            $byId[$r->type.':'.($r->id !== '' ? $r->id : $r->parent)] = $r;
        }
        $this->assertSame("My body.\n\nSecond paragraph.", $byId['body:D_1']->body);
        $this->assertSame('Mine to edit.', $byId['comment:DC_mine']->body);
        $this->assertTrue($byId['reply-to:DC_mine']->isEmpty());
        $this->assertTrue($byId['new-comment:']->isEmpty());
    }

    public function test_parses_user_edits_and_filled_slots(): void
    {
        $format = new DocFormat();
        $md = $format->render($this->discussion(), 'o/r');
        $md = str_replace('Mine to edit.', "Edited body.\nNew line.", $md);
        $md = str_replace(
            "<!--bithug:new-comment-->\n\n<!--/bithug:new-comment-->",
            "<!--bithug:new-comment-->\nA brand new comment.\n<!--/bithug:new-comment-->",
            $md,
        );

        $regions = $format->parse($md)['regions'];
        $edited = $this->find($regions, 'comment', 'DC_mine');
        $created = $this->find($regions, 'new-comment', '');

        $this->assertSame("Edited body.\nNew line.", $edited->body);
        $this->assertSame('A brand new comment.', $created->body);
        $this->assertFalse($created->isEmpty());
    }

    /**
     * @param  list<Region>  $regions
     */
    private function find(array $regions, string $type, string $id): Region
    {
        foreach ($regions as $r) {
            if ($r->type === $type && ($id === '' || $r->id === $id)) {
                return $r;
            }
        }
        $this->fail("region $type/$id not found");
    }
}
