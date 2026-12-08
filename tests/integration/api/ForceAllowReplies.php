<?php

namespace ErnestDefoe\Teaser\Tests\integration\api;

use Flarum\Discussion\Discussion;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

/** Plays a private-discussions extension that force-allows replies. */
class ForceAllowReplies extends AbstractPolicy
{
    public function reply(User $actor, Discussion $discussion): string
    {
        return $this->forceAllow();
    }
}
