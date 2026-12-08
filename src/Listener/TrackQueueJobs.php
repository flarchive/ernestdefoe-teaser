<?php

namespace ErnestDefoe\Teaser\Listener;

use ErnestDefoe\Teaser\Gate;
use Flarum\Notification\Job\SendEmailNotificationJob;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;

/**
 * A queue worker lives for many jobs: the gate starts each one fresh (the
 * premium tags or a member's groups may have changed), and knows when core's
 * email-notification job runs, whose recipients were already filtered.
 */
class TrackQueueJobs
{
    public function __construct(private readonly Gate $gate)
    {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(JobProcessing::class, function (JobProcessing $event): void {
            $this->gate->flush(true);
            $this->gate->mailing = $event->job->resolveName() === SendEmailNotificationJob::class;
        });
        $events->listen([JobProcessed::class, JobExceptionOccurred::class], function (): void {
            $this->gate->mailing = false;
        });
    }
}
