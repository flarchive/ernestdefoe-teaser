<?php

namespace ErnestDefoe\Teaser;

use Flarum\Foundation\AbstractServiceProvider;

class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        // One per request (or queue job, see Listener\TrackQueueJobs): it memoises settings and tags.
        $this->container->singleton(Gate::class);
    }
}
