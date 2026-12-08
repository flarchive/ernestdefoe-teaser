<?php

namespace ErnestDefoe\Teaser\Listener;

use ErnestDefoe\Teaser\Gate;
use Flarum\Discussion\Discussion;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Nobody restricted is notified about a premium discussion, by any driver
 * (alert, email, push, realtime). An email prints the post (the plain-text
 * part its raw source), and an alert links to a reply they can't open.
 * Covers core's subscriptions, mentions and fof/follow-tags: every discussion
 * and post the blueprint carries is checked, not only its subject.
 */
class WithholdNotifications
{
    public function __construct(private readonly Gate $gate)
    {
    }

    /**
     * @param list<User> $recipients
     * @return list<User>
     */
    public function __invoke(BlueprintInterface $blueprint, array $recipients): array
    {
        if ($recipients === [] || ! $this->gate->active()) {
            return $recipients;
        }

        $items = [];
        foreach ([$blueprint->getSubject(), ...array_values(get_object_vars($blueprint))] as $model) {
            if ($model instanceof Post && (int) $model->discussion_id > 0) {
                $author = $model->user_id;
                $items[] = [(int) $model->discussion_id, is_numeric($author) ? (int) $author : null];
            } elseif ($model instanceof Discussion && (int) $model->id > 0) {
                $items[] = [(int) $model->id, null];
            }
        }

        $this->gate->prime(array_column($items, 0));

        // Only a premium discussion withholds anything: the common case asks nothing of the recipients.
        $items = array_values(array_filter($items, fn (array $item) => $this->gate->isPremium($item[0])));
        if ($items === []) {
            return $recipients;
        }

        // Whether each recipient is premium needs their groups: one query for all of them.
        (new Collection($recipients))->loadMissing('groups');

        return array_values(array_filter($recipients, function (User $user) use ($items) {
            foreach ($items as [$discussion, $author]) {
                if ($author !== null ? $this->gate->withholds($user, $discussion, $author) : $this->gate->restricted($user, $discussion)) {
                    return false;
                }
            }

            return true;
        }));
    }
}
