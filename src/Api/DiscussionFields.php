<?php

namespace ErnestDefoe\Teaser\Api;

use ErnestDefoe\Teaser\Gate;
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;

/**
 * `premiumTeaser` tells the forum that this discussion is premium for the current
 * reader, so it fades the opening lines into the box and offers no reply.
 * False for premium members, admins and moderators (Karl's field).
 */
class DiscussionFields
{
    public function __construct(private readonly Gate $gate)
    {
    }

    /** @return list<Schema\Boolean> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('premiumTeaser')
                ->get(fn (Discussion $discussion, Context $context) => $this->gate->restrictedDiscussion($context->getActor(), $discussion)),
        ];
    }
}
