<?php

namespace ErnestDefoe\Teaser\Access;

use ErnestDefoe\Teaser\Gate;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Replies in a premium discussion are left out of every post query (the
 * discussion page, /api/posts, profiles, search, feeds, includes) for a
 * restricted reader. The first post stays, rendered as its opening lines,
 * except while searching (Gate::$searching); their own posts stay too.
 *
 * Karl's version kept the replies and emptied their bodies, so their
 * existence, authors, dates, likes and mentions still went out.
 */
class ScopePostVisibility
{
    public function __construct(private readonly Gate $gate)
    {
    }

    /** @param Builder<\Flarum\Post\Post> $query */
    public function __invoke(User $actor, Builder $query): void
    {
        if (! $this->gate->active() || $this->gate->canSee($actor)) {
            return;
        }

        $tags = $this->gate->premiumTagIds();
        $searching = $this->gate->searching;

        $query->where(function (Builder $q) use ($actor, $tags, $searching) {
            $q->whereNotIn('posts.discussion_id', fn (QueryBuilder $sub) => $sub->select('discussion_id')->from('discussion_tag')->whereIn('tag_id', $tags));

            if (! $searching) {
                $q->orWhere('posts.number', 1);
            }
            if (! $actor->isGuest()) {
                $q->orWhere('posts.user_id', $actor->id);
            }
        });
    }
}
