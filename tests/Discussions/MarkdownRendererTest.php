<?php

declare(strict_types=1);

namespace Bithug\Tests\Discussions;

use Bithug\Discussions\Discussion;
use Bithug\Discussions\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    private function discussion(): Discussion
    {
        return Discussion::fromNode([
            'number' => 5137,
            'title' => '[process] ADR draft',
            'body' => "Line one.\nLine two.",
            'url' => 'https://github.com/acme/widgets/discussions/5137',
            'createdAt' => '2026-12-12T09:46:45Z',
            'updatedAt' => '2026-12-14T01:21:19Z',
            'author' => ['login' => 'octocat'],
            'category' => ['name' => 'Decisions'],
            'comments' => [
                'totalCount' => 1,
                'nodes' => [[
                    'author' => ['login' => 'reviewer'],
                    'createdAt' => '2026-12-13T00:00:00Z',
                    'body' => 'Looks good.',
                    'isAnswer' => true,
                    'replies' => [
                        'totalCount' => 1,
                        'nodes' => [[
                            'author' => ['login' => 'octocat'],
                            'createdAt' => '2026-12-13T01:00:00Z',
                            'body' => "Thanks!\nNoted.",
                        ]],
                    ],
                ]],
            ],
        ]);
    }

    public function test_it_renders_frontmatter_body_and_threaded_comments(): void
    {
        $md = (new MarkdownRenderer())->render($this->discussion());

        $this->assertStringContainsString("number: 5137\n", $md);
        $this->assertStringContainsString('title: "[process] ADR draft"', $md);
        $this->assertStringContainsString("author: octocat\n", $md);
        $this->assertStringContainsString("category: Decisions\n", $md);
        $this->assertStringContainsString("# [process] ADR draft\n", $md);
        $this->assertStringContainsString("Line one.\nLine two.", $md);
        $this->assertStringContainsString('### reviewer · 2026-12-13T00:00:00Z · ✅ Answer', $md);
        $this->assertStringContainsString("> Thanks!\n> Noted.", $md);
    }

    public function test_title_drives_a_slugged_filename(): void
    {
        $this->assertSame('5137-process-adr-draft.md', $this->discussion()->filename());
    }

    public function test_slashes_are_not_escaped_in_the_title(): void
    {
        $d = Discussion::fromNode(['number' => 1, 'title' => 'a/b', 'body' => '']);
        $md = (new MarkdownRenderer())->render($d);

        $this->assertStringContainsString('title: "a/b"', $md);
    }
}
