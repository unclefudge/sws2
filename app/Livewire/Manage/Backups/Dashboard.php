<?php

namespace App\Livewire\Manage\Backups;

use App\Services\Backups\BackupArchives;
use App\Services\Backups\BackupRuns;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class Dashboard extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $tab = 'archives';
    public string $search = '';
    public string $status = '';
    public string $message = '';
    public bool $warning = false;

    public function boot(BackupArchives $archives): void
    {
        // boot runs on initial mount AND subsequent Livewire requests.
        $archives->authorise();
    }

    public function refreshArchives(BackupArchives $archives): void
    {
        $archives->authorise();
        if ($archives->enabled()) {
            $archives->forget();
        }
    }

    public function runBackup(BackupArchives $archives, BackupRuns $runs): void
    {
        $archives->authorise();
        abort_unless($archives->enabled(), 403);
        $this->enqueue($runs, 'backup');
    }

    public function verifyArchive(string $archive, BackupArchives $archives, BackupRuns $runs): void
    {
        $archives->authorise();
        abort_unless($archives->enabled(), 403);
        abort_unless($archives->validName($archive), 404);
        $this->enqueue($runs, 'verify', $archive);
    }

    private function enqueue(BackupRuns $runs, string $action, ?string $archive = null): void
    {
        try {
            $runs->enqueue($action, $archive);
            $this->message = 'Operation queued. Check Run history for progress.';
            $this->warning = false;
            $this->tab = 'history';
        } catch (Throwable $e) {
            report($e);
            $this->message = 'Unable to queue operation. Check for an active job or unavailable backup storage.';
            $this->warning = true;
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage('historyPage');
    }

    public function updatedStatus(): void
    {
        $this->resetPage('historyPage');
    }

    public function render()
    {
        $archives = app(BackupArchives::class);
        $archives->authorise();
        $enabled = $archives->enabled();
        $installed = Schema::hasTable('system_backup_runs');
        $listing = $health = null;
        $storageError = false;
        $history = null;
        $active = false;
        $verified = collect();
        $lastRun = null;

        if ($enabled) {
            try {
                $listing = $archives->listing();
                $health = $archives->health($listing);
            } catch (Throwable $e) {
                $storageError = true;
                report($e);
            }
        }
        // In DEV do not enumerate, download, queue, or expose copied audit
        // history from the production database. Use the empty UI preview.
        if ($enabled && $installed) {
            $runs = app(BackupRuns::class);
            $active = $runs->query()->whereIn('status', ['queued', 'running'])->exists();
            $lastRun = $runs->query()->where('action', 'backup')->where('status', 'successful')->latest('finished_at')->first();
            $verifyIds = $runs->query()->where('action', 'verify')->whereNotNull('archive')
                ->whereIn('status', ['successful', 'failed'])->selectRaw('MAX(id)')->groupBy('archive');
            $verified = $runs->query()->whereIn('id', $verifyIds)->get()->keyBy('archive');
            $history = $runs->query()
                ->when(in_array($this->status, ['queued', 'running', 'successful', 'failed', 'missed'], true),
                    fn ($q) => $q->where('status', $this->status))
                ->when($this->search !== '', function ($q) {
                    $term = substr($this->search, 0, 100);
                    $q->where(fn ($q) => $q->where('archive', 'like', '%'.$term.'%')
                        ->orWhere('action', 'like', '%'.$term.'%')
                        ->orWhere('trigger', 'like', '%'.$term.'%'));
                })
                ->orderByDesc('id')->paginate(20, ['*'], 'historyPage');
        }
        $rows = collect($listing['rows'] ?? [])->filter(fn ($row) =>
            $this->search === '' || stripos($row['name'], substr($this->search, 0, 100)) !== false
        );

        return view('livewire.manage.backups.dashboard', compact(
            'enabled', 'installed', 'listing', 'health', 'storageError', 'history',
            'active', 'verified', 'lastRun', 'rows'
        ));
    }
}
