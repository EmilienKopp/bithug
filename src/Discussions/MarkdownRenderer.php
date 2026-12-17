<?php

declare(strict_types=1);

namespace Bithug\Discussions;

/**
 * Renders a {@see Discussion} to a self-contained markdown document: YAML
 * frontmatter, the body, then the comment thread with replies as blockquotes.
 */
final class MarkdownRenderer
{
    public function render(Discussion $discussion): string
    {
        $out = $this->frontmatter($discussion);
        $out .= '# '.$discussion->title."\n\n";
        $out .= rtrim($discussion->body, "\n")."\n";

        if ($discussion->comments !== []) {
            $out .= "\n---\n\n## Comments\n";
            foreach ($discussion->comments as $comment) {
                $out .= "\n".$this->comment($comment);
            }
        }

        return $out;
    }

    private function frontmatter(Discussion $d): string
    {
        return "---\n"
            .'number: '.$d->number."\n"
            .'title: '.json_encode($d->title, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n"
            .'author: '.$d->author."\n"
            .'category: '.$d->category."\n"
            .'created: '.$d->createdAt."\n"
            .'updated: '.$d->updatedAt."\n"
            .'url: '.$d->url."\n"
            ."---\n\n";
    }

    private function comment(Comment $c): string
    {
        $marker = $c->isAnswer ? ' · ✅ Answer' : '';
        $out = '### '.$c->author.' · '.$c->createdAt.$marker."\n\n";
        $out .= rtrim($c->body, "\n")."\n";

        foreach ($c->replies as $reply) {
            $out .= "\n**↳ ".$reply->author.' · '.$reply->createdAt."**\n\n";
            $out .= $this->blockquote($reply->body)."\n";
        }

        return $out;
    }

    private function blockquote(string $body): string
    {
        $lines = explode("\n", rtrim($body, "\n"));

        return implode("\n", array_map(static fn (string $l): string => '> '.$l, $lines));
    }
}
