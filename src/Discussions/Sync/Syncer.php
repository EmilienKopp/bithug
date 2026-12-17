<?php

declare(strict_types=1);

namespace Bithug\Discussions\Sync;

use Throwable;

/**
 * Executes a {@see Plan} against GitHub, guarding every edit: before updating a
 * comment or the discussion body, it reads the current remote body and refuses
 * if it moved since the last pull (a conflict), so a stale local edit never
 * clobbers someone else's change. Creates have no baseline and always apply.
 *
 * On success it advances the baseline in {@see SyncState} so the same edit is
 * not pushed twice. In dry-run it performs only the read-only conflict checks.
 */
final class Syncer
{
    public function __construct(private readonly Mutations $mutations)
    {
    }

    public function push(Plan $plan, SyncState $state, bool $dryRun = false): PushResult
    {
        $result = new PushResult();

        foreach ($plan->actions as $action) {
            try {
                $action->isCreate()
                    ? $this->create($plan, $action, $state, $dryRun, $result)
                    : $this->update($action, $state, $dryRun, $result);
            } catch (Throwable $e) {
                $result->errors[] = $action->label().': '.$e->getMessage();
            }
        }

        return $result;
    }

    private function update(Action $action, SyncState $state, bool $dryRun, PushResult $result): void
    {
        $remote = $this->mutations->nodeBody($action->id);
        if ($remote === null) {
            $result->errors[] = $action->label().': gone from GitHub (re-pull)';

            return;
        }
        // Remote moved since pull → conflict; leave it for the user to re-pull.
        if ($state->changed($action->id, $remote)) {
            $result->conflicts[] = $action->label();

            return;
        }
        if ($dryRun) {
            $result->applied[] = $action->label();

            return;
        }

        $saved = $action->kind === 'update-body'
            ? $this->mutations->updateDiscussionBody($action->id, $action->body)
            : $this->mutations->updateComment($action->id, $action->body);
        $state->set($action->id, $saved);
        $result->applied[] = $action->label();
    }

    private function create(Plan $plan, Action $action, SyncState $state, bool $dryRun, PushResult $result): void
    {
        if ($dryRun) {
            $result->created[] = $action->label();

            return;
        }

        $reply = $action->kind === 'create-reply' ? $action->parent : null;
        $created = $this->mutations->addComment($plan->discussion, $action->body, $reply);
        if ($created['id'] !== '') {
            $state->set($created['id'], $created['body']);
        }
        $result->created[] = $action->label();
    }
}
