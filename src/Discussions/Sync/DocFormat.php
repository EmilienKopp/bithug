<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use Bithug\Discussions\Comment;
use Bithug\Discussions\Discussion;
use Bithug\Discussions\Reply;

/**
 * Renders a discussion to an editable local file and parses the editable
 * regions back out. Your own body/comments/replies are wrapped in
 * `<!--bithug:...-->` anchors carrying their node id; others' comments are
 * plain quoted context. Create-slots let you add new comments and replies.
 *
 * render() and parse() round-trip: parsing a freshly rendered file yields the
 * same body text for every anchored region.
 */
final class DocFormat
{
    public function render(Discussion $d, string $repo): string
    {
        $out = "---\n"
            .'discussion: '.$d->id."\n"
            .'repo: '.$repo."\n"
            .'number: '.$d->number."\n"
            .'title: '.json_encode($d->title, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
            .'url: '.$d->url."\n"
            .'pulled: '.$d->updatedAt."\n"
            ."---\n\n"
            ."<!-- Edit inside the bithug anchors; text outside them is context and is ignored on push. -->\n\n"
            .'# '.$d->title."\n\n";

        $out .= $this->bodyBlock($d);
        $out .= "## Comments\n\n";

        foreach ($d->comments as $c) {
            $out .= $this->commentBlock($c);
            foreach ($c->replies as $r) {
                $out .= $this->replyBlock($r);
            }
            $out .= $this->slot('reply-to', ['parent' => $c->id], '_(reply to this thread)_');
        }

        $out .= $this->slot('new-comment', [], '_(new top-level comment)_');

        return $out;
    }

    private function bodyBlock(Discussion $d): string
    {
        $body = rtrim($d->body, "\n");
        if ($d->viewerDidAuthor && $d->id !== '') {
            return $this->open('body', ['id' => $d->id])."\n".$body."\n".$this->close('body')."\n\n";
        }

        return $body."\n\n";
    }

    private function commentBlock(Comment $c): string
    {
        $head = '### '.$c->author.' · '.$c->createdAt
            .($c->isAnswer ? ' · ✅' : '').($c->viewerDidAuthor ? ' · (you)' : '')."\n\n";
        $body = rtrim($c->body, "\n");
        if ($c->viewerDidAuthor && $c->id !== '') {
            return $head.$this->open('comment', ['id' => $c->id])."\n".$body."\n".$this->close('comment')."\n\n";
        }

        return $head.$body."\n\n";
    }

    private function replyBlock(Reply $r): string
    {
        $head = '**↳ '.$r->author.' · '.$r->createdAt.($r->viewerDidAuthor ? ' · (you)' : '')."**\n\n";
        $body = rtrim($r->body, "\n");
        if ($r->viewerDidAuthor && $r->id !== '') {
            return $head.$this->open('reply', ['id' => $r->id])."\n".$body."\n".$this->close('reply')."\n\n";
        }

        return $head.$body."\n\n";
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function slot(string $type, array $attrs, string $hint): string
    {
        return $hint."\n".$this->open($type, $attrs)."\n\n".$this->close($type)."\n\n";
    }

    /**
     * @param  array<string, string>  $attrs
     */
    private function open(string $type, array $attrs): string
    {
        $parts = ['bithug:'.$type];
        foreach ($attrs as $k => $v) {
            if ($v !== '') {
                $parts[] = $k.'='.$v;
            }
        }

        return '<!--'.implode(' ', $parts).'-->';
    }

    private function close(string $type): string
    {
        return '<!--/bithug:'.$type.'-->';
    }

    /**
     * @return array{meta: array<string, string>, regions: list<Region>}
     */
    public function parse(string $content): array
    {
        return [
            'meta' => $this->frontmatter($content),
            'regions' => $this->regions($content),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function frontmatter(string $content): array
    {
        if (preg_match('/^---\n(.*?)\n---/s', $content, $m) !== 1) {
            return [];
        }
        $meta = [];
        foreach (explode("\n", $m[1]) as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $kv) === 1) {
                $meta[$kv[1]] = trim($kv[2], " \t\"");
            }
        }

        return $meta;
    }

    /**
     * @return list<Region>
     */
    private function regions(string $content): array
    {
        $lines = explode("\n", $content);
        $regions = [];
        $open = null;
        $attrs = [];
        $buffer = [];

        foreach ($lines as $line) {
            if ($open === null) {
                if (preg_match('/^\s*<!--bithug:([\w-]+)([^>]*)-->\s*$/', $line, $m) === 1) {
                    $open = $m[1];
                    $attrs = $this->attrs($m[2]);
                    $buffer = [];
                }

                continue;
            }
            if (preg_match('/^\s*<!--\/bithug:'.preg_quote($open, '/').'-->\s*$/', $line) === 1) {
                $regions[] = new Region(
                    type: $open,
                    id: $attrs['id'] ?? '',
                    parent: $attrs['parent'] ?? '',
                    body: trim(implode("\n", $buffer), "\n"),
                );
                $open = null;

                continue;
            }
            $buffer[] = $line;
        }

        return $regions;
    }

    /**
     * @return array<string, string>
     */
    private function attrs(string $raw): array
    {
        $attrs = [];
        foreach (preg_split('/\s+/', trim($raw)) ?: [] as $pair) {
            if ($pair !== '' && str_contains($pair, '=')) {
                [$k, $v] = explode('=', $pair, 2);
                $attrs[$k] = $v;
            }
        }

        return $attrs;
    }
}
