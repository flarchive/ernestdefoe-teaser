<?php

namespace ErnestDefoe\Teaser\Access;

use ErnestDefoe\Teaser\Gate;
use Flarum\Discussion\Discussion;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/**
 * Replies in a premium discussion take being premium (Karl's policy, now
 * asking the injected Gate). Refused by the gate, not only hidden by the UI, with forceDeny so another
 * extension's forceAllow for `reply` (private discussions) can't reopen it:
 * `canReply` reads this, and creating a post checks `reply` first. Readers
 * who see premium content get null, so core's normal permissions decide.
 */
class DiscussionPolicy extends AbstractPolicy
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function reply(User $actor, Discussion $discussion): ?string
    {
        return $this->gate->restrictedDiscussion($actor, $discussion) ? $this->forceDeny() : null;
    }
}
