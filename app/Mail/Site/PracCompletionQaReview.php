<?php

namespace App\Mail\Site;

use Illuminate\Mail\Mailable;

class PracCompletionQaReview extends Mailable
{
    public function __construct(
        public string  $siteName,
        public ?string $supervisorName,
        public array   $checklists,
    )
    {
    }

    public function build()
    {
        return $this->subject("{$this->siteName} - Prac Completion QA review")->markdown('emails.site.prac-completion-qa-review');

    }
}
