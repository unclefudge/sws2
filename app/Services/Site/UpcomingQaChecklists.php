<?php

namespace App\Services\Site;

use App\Models\Site\Site;
use App\Models\Site\SiteQa;
use Illuminate\Database\Eloquent\Collection;

class UpcomingQaChecklists
{
    public function templates(int $companyId): Collection
    {
        return SiteQa::where('company_id', $companyId)
            ->where('master', 1)->where('status', 1)->orderBy('name')->get();
    }

    public function forSite(Site $site, Collection $templates): array
    {
        $checklists = [];

        foreach ($templates as $template) {
            if ($site->hasTemplateQa($template->id)) {
                continue;
            }

            $plan = $site->nextPlannedQa($template->id);
            $checklists[] = [
                'sort_date' => $plan?->from?->format('Ymd') ?? '99999999',
                'date' => $plan?->from?->format('M d') ?? '-',
                'name' => $template->name,
                'task' => $plan ? $plan->task?->code : $template->tasks()->pluck('code')->implode(', '),
                'template' => $template->id,
            ];
        }

        // Templates already come in name order. A stable sort keeps all
        // checklists when two or more are due on the same date.
        usort($checklists, fn(array $a, array $b) => $a['sort_date'] <=> $b['sort_date']);

        return $checklists;
    }
}
