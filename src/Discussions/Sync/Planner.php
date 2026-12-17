<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

/**
 * Turns parsed regions + the pull-time baseline into the list of pending
 * changes. This is a purely local diff (no network): an anchored region whose
 * text no longer matches its baseline is an edit; a non-empty create-slot is a
 * new comment or reply. The remote conflict check happens later, at push.
 */
final class Planner
{
    /**
     * @param  list<Region>  $regions
     */
    public function plan(array $regions, SyncState $state): Plan
    {
        $actions = [];

        foreach ($regions as $region) {
            if (in_array($region->type, ['body', 'comment', 'reply'], true)) {
                if ($region->id !== '' && $state->changed($region->id, $region->body)) {
                    $actions[] = new Action(
                        kind: 'update-'.$region->type,
                        body: $region->body,
                        id: $region->id,
                    );
                }

                continue;
            }
            if ($region->type === 'reply-to' && ! $region->isEmpty() && $region->parent !== '') {
                $actions[] = new Action(kind: 'create-reply', body: $region->body, parent: $region->parent);

                continue;
            }
            if ($region->type === 'new-comment' && ! $region->isEmpty()) {
                $actions[] = new Action(kind: 'create-comment', body: $region->body);
            }
        }

        return new Plan($state->discussion, $state->repo, $state->number, $actions);
    }
}
