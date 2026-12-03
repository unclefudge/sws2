<?php

namespace App\Scheduled\Reports;

use App\Mail\Site\PracCompletionQaReview;
use App\Models\Scheduled\ScheduledRun;
use App\Models\Site\Planner\SitePlanner;
use App\Scheduled\Contracts\ScheduledOperationHandler;
use App\Scheduled\ScheduledDynamicRecipientResolver;
use App\Scheduled\ScheduledReportMailer;
use App\Scheduled\ScheduledRunContext;
use App\Services\Site\UpcomingQaChecklists;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class PracCompletionQaReviewReport implements ScheduledOperationHandler
{
    public const KEY = 'nightly.prac_completion_qa_review';

    public function __construct(
        private ScheduledDynamicRecipientResolver $recipients,
        private ScheduledReportMailer             $mailer,
        private ScheduledRunContext               $context,
        private UpcomingQaChecklists              $checklists,
    )
    {
    }

    public static function scheduledOperation(): array
    {
        return [
            'key' => self::KEY,
            'name' => 'Prac Completion QA review',
            'category' => 'report',
            'description' => 'Asks the assigned Supervisor to review the upcoming QA checklists when Prac Completion starts.',
            'schedule' => ['type' => 'daily', 'time' => '00:05'],
            'recipients' => 'Assigned Site Supervisor (To) and configured CC recipients',
            'dynamicRecipients' => [
                ['key' => 'site_supervisor', 'label' => 'Site Supervisor', 'delivery' => 'to', 'required' => true],
            ],
            'configuredCcOnly' => true,
            'clientConfigurable' => true,
        ];
    }

    public function handle(): int
    {
        $run = ScheduledRun::find($this->context->runId());
        while ($run?->retry_of_id && $run->retryOf) {
            $run = $run->retryOf;
        }

        $date = ($run?->scheduled_for ?? now())->toDateString();
        $plans = SitePlanner::query()->with('site.supervisor')
            ->where('task_id', 265)->whereDate('from', $date)
            ->whereHas('site', fn($query) => $query->where('company_id', 3)->where('status', 1)->whereNull('special'))
            ->orderBy('id')->get()->unique('site_id');

        echo "Prac Completion sites starting on {$date}: {$plans->count()}.\n";
        if ($plans->isEmpty()) {
            return 0;
        }

        $templates = $this->checklists->templates(3);
        $sent = 0;
        $missingSupervisors = [];

        foreach ($plans as $plan) {
            $site = $plan->site;
            $supervisor = $site->supervisor;
            $recipients = $this->recipients->user('site_supervisor', 'Site Supervisor', $supervisor);
            if (empty($recipients[0]['email'])) {
                $missingSupervisors[] = $site->name;
                continue;
            }

            $deliveryKey = self::KEY . ":{$date}:{$site->id}";
            $sent += Cache::lock($deliveryKey . ':lock', 600)->block(5, function () use ($deliveryKey, $site, $supervisor, $templates, $recipients) {
                if (Cache::has($deliveryKey)) {
                    return 0;
                }

                $this->mailer->send(
                    new PracCompletionQaReview($site->name, $supervisor->firstname, $this->checklists->forSite($site, $templates)),
                    $recipients,
                );

                Cache::put($deliveryKey, true, now()->addDays(30));
                echo "Sent Prac Completion QA review for [{$site->id}] {$site->name}.\n";

                return 1;
            });
        }

        if ($missingSupervisors) {
            throw new RuntimeException('Missing an active Supervisor with a valid email for: ' . implode(', ', $missingSupervisors));
        }

        return $sent;
    }
}
