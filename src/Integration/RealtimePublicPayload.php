<?php

namespace ErnestDefoe\Teaser\Integration;

use ErnestDefoe\Teaser\Gate;
use Flarum\Database\AbstractModel;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Realtime\Push\Payload\Generator;
use Flarum\User\User;

/**
 * flarum/realtime pushes each change twice: to every connected member, built
 * for them (gated like any API read), and on the public channel, built as a
 * guest. Members receive both, so the guest's copy (the opening lines, and
 * `premiumTeaser: true`) would overwrite what a premium member may read, and their
 * page would turn into the teaser. On the public channel, anything from a
 * premium discussion goes out as ids and relationships only.
 *
 * A decorator, not a rebinding: other extensions (Spoiler Shield) bind their
 * own Generator, and wrapping keeps theirs.
 */
class RealtimePublicPayload extends Generator
{
    /** @phpstan-ignore constructor.missingParentCall (every call is delegated to $inner) */
    public function __construct(
        private readonly Generator $inner,
        private readonly Gate $gate,
    ) {
    }

    public function __invoke(AbstractModel $subject, ?User $recipient = null, ?array $includes = null): ?array
    {
        $payload = ($this->inner)($subject, $recipient, $includes);

        if ($recipient !== null || $payload === null || ! $this->gate->active()) {
            return $payload;
        }

        $discussion = match (true) {
            $subject instanceof Discussion => (int) $subject->id,
            $subject instanceof Post => (int) $subject->discussion_id,
            default => 0,
        };

        if ($discussion <= 0 || ! $this->gate->isPremium($discussion)) {
            return $payload;
        }

        $strip = function (mixed $resource): mixed {
            if (is_array($resource) && in_array($resource['type'] ?? null, ['discussions', 'posts'], true)) {
                unset($resource['attributes']);
            }

            return $resource;
        };

        if (is_array($payload['data'] ?? null) && isset($payload['data']['type'])) {
            $payload['data'] = $strip($payload['data']);
        }
        if (is_array($payload['included'] ?? null)) {
            $payload['included'] = array_map($strip, $payload['included']);
        }

        return $payload;
    }
}
