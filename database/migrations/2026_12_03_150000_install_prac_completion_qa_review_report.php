<?php

use App\Models\Scheduled\ScheduledOperationDefinition;
use App\Scheduled\Reports\PracCompletionQaReviewReport;
use App\Scheduled\ScheduledOperationRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $report = app(ScheduledOperationRegistry::class)->installHandler(PracCompletionQaReviewReport::KEY);

            foreach (['construct@capecod.com.au' => 'Construct', 'kirstie@capecod.com.au' => 'Kirstie Silk'] as $email => $label) {
                $report->recipientRules()->firstOrCreate(
                    ['delivery_type' => 'cc', 'source_type' => 'manual', 'source_value' => $email],
                    ['label' => $label, 'enabled' => true, 'sort_order' => $report->recipientRules()->count()],
                );
            }
        });
    }

    public function down(): void
    {
        ScheduledOperationDefinition::where('task_key', PracCompletionQaReviewReport::KEY)->delete();
    }
};
