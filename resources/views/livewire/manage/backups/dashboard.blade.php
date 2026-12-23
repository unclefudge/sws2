<div wire:poll.30s>
    <div class="portlet light bordered">
        <div class="portlet-title">
            <div class="caption">
                <i class="fa fa-database"></i>
                <span class="caption-subject font-green-haze bold uppercase">System Backups</span>
            </div>
            <div class="actions">
                @if($enabled)
                    <button type="button" class="btn btn-default btn-sm" wire:click="refreshArchives" wire:loading.attr="disabled">
                        <i class="fa fa-refresh"></i> Refresh
                    </button>
                @endif
                @if($enabled && $installed)
                    <button type="button" class="btn green btn-sm" wire:click="runBackup"
                            wire:confirm="Queue a new full production backup?"
                            wire:loading.attr="disabled" @disabled($active || $storageError)>
                        <i class="fa fa-plus"></i> Run Backup
                    </button>
                @endif
            </div>
        </div>
        <div class="portlet-body">
            @php
                $size = fn ($bytes) => number_format($bytes / 1048576, 1).' MB';
                $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y g:i a') : '—';
                $timestamp = fn ($value) => \Illuminate\Support\Carbon::createFromTimestamp($value, config('app.timezone'))->format('d/m/Y g:i a');
            @endphp
            @if(!$enabled)
                <div class="note note-info"><strong>Non-production preview.</strong> Production storage, downloads and backup actions are disabled here.</div>
            @elseif(!$installed)
                <div class="note note-warning">Backup history is not installed. Run the database migration before enabling backup actions.</div>
            @endif
            @if($storageError)
                <div class="note note-danger"><i class="fa fa-exclamation-triangle"></i> Backup storage could not be checked. See the Laravel log.</div>
            @elseif($health)
                <div class="note {{ $health['healthy'] ? 'note-success' : 'note-danger' }}">
                    <strong>{{ $health['healthy'] ? 'Backup storage healthy' : 'Backup storage needs attention' }}</strong> — DigitalOcean Spaces
                    <span class="pull-right">Checked {{ $timestamp($listing['checked_at']) }}</span>
                </div>
            @endif
            @if($message)
                <div class="alert {{ $warning ? 'alert-warning' : 'alert-success' }}">{{ $message }}</div>
            @endif
            @if($active)
                <div class="alert alert-info"><i class="fa fa-clock-o"></i> A backup operation is queued or running.</div>
            @endif

            <div class="row">
                <div class="col-sm-3">
                    <div class="well well-sm">
                        <small class="text-muted">Latest stored archive</small>
                        <h4 class="bold">{{ !empty($health['latest']) ? $timestamp($health['latest']['modified']) : '—' }}</h4>
                        <small>{{ !empty($health['latest']) ? $size($health['latest']['bytes']) : 'No archive checked' }}</small>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="well well-sm">
                        <small class="text-muted">Stored backups</small>
                        <h4 class="bold">{{ $health['count'] ?? '—' }}</h4>
                        <small>Archives in Spaces</small>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="well well-sm">
                        <small class="text-muted">Total storage</small>
                        <h4 class="bold">{{ $health ? $size($health['bytes']) : '—' }}</h4>
                        <small>{{ $health ? $size($health['max_bytes']).' health threshold' : 'Storage not checked' }}</small>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="well well-sm">
                        <small class="text-muted">Last recorded backup success</small>
                        <h4 class="bold">{{ $date($lastRun?->finished_at) }}</h4>
                        <small>Run history since installation</small>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs">
                <li class="{{ $tab === 'archives' ? 'active' : '' }}"><a href="#" wire:click.prevent="$set('tab', 'archives')">Backup archives</a></li>
                <li class="{{ $tab === 'history' ? 'active' : '' }}"><a href="#" wire:click.prevent="$set('tab', 'history')">Run history</a></li>
                <li class="{{ $tab === 'settings' ? 'active' : '' }}"><a href="#" wire:click.prevent="$set('tab', 'settings')">Schedule &amp; retention</a></li>
            </ul>

            @if($tab === 'archives')
                <div class="row margin-bottom-10">
                    <div class="col-sm-5"><input type="search" class="form-control" maxlength="100" placeholder="Search archive filename" aria-label="Search archives" wire:model.live.debounce.400ms="search"></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead><tr><th>Archive</th><th>Stored at</th><th>Size</th><th>Integrity check</th><th>Actions</th></tr></thead>
                        <tbody>
                        @forelse($rows as $row)
                            <tr wire:key="archive-{{ sha1($row['name']) }}">
                                <td>{{ $row['name'] }}</td>
                                <td>{{ $timestamp($row['modified']) }}</td>
                                <td>{{ $size($row['bytes']) }}</td>
                                <td>
                                    @php($check = $verified->get($row['name']))
                                    @if($check && $check->finished_at && \Illuminate\Support\Carbon::parse($check->finished_at)->timestamp >= $row['modified'])
                                        <span class="{{ $check->status === 'successful' ? 'font-green' : 'font-red' }}">
                                            {{ $check->status === 'successful' ? 'Passed' : 'Failed' }} — {{ $date($check->finished_at) }}
                                        </span>
                                    @else
                                        <span class="text-muted">Not checked</span>
                                    @endif
                                </td>
                                <td>
                                    @if($enabled && $row['supported'])
                                        <a class="btn btn-default btn-xs" href="{{ route('system-backups.download', ['archive' => $row['name']]) }}"><i class="fa fa-download"></i> Download</a>
                                        @if($installed)
                                            <button class="btn btn-default btn-xs" type="button" wire:click="verifyArchive(@js($row['name']))"
                                                    wire:loading.attr="disabled" @disabled($active)>Verify ZIP</button>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted text-center">No matching archives to display.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="help-block">Verification checks the ZIP and SQL dump, not whether the database can be restored. Downloads contain confidential production data.</p>
            @elseif($tab === 'history')
                <div class="row margin-bottom-10">
                    <div class="col-sm-5"><input type="search" class="form-control" maxlength="100" placeholder="Search archive or operation" wire:model.live.debounce.400ms="search" aria-label="Search history"></div>
                    <div class="col-sm-3">
                        <select class="form-control" wire:model.live="status" aria-label="Filter status">
                            <option value="">All statuses</option>
                            @foreach(['queued','running','successful','failed','missed'] as $option)
                                <option value="{{ $option }}">{{ ucfirst($option) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped table-bordered">
                        <thead><tr><th>Date</th><th>Operation</th><th>Trigger</th><th>Status</th><th>Duration</th><th>Archive / result</th><th>Alert sent</th></tr></thead>
                        <tbody>
                        @forelse($history ?? [] as $run)
                            <tr wire:key="run-{{ $run->id }}">
                                <td>{{ $date($run->created_at) }}</td>
                                <td>{{ ucfirst($run->action) }}</td>
                                <td>{{ ucfirst($run->trigger) }}{{ $run->user_id ? ' (#'.$run->user_id.')' : '' }}</td>
                                <td><span class="label label-{{ match($run->status) { 'successful' => 'success', 'failed', 'missed' => 'danger', 'running' => 'info', default => 'default' } }}">{{ strtoupper($run->status) }}</span></td>
                                <td>{{ $run->started_at && $run->finished_at ? round(abs(\Illuminate\Support\Carbon::parse($run->started_at)->diffInSeconds(\Illuminate\Support\Carbon::parse($run->finished_at)))).' s' : '—' }}</td>
                                <td>{{ $run->archive }} @if($run->archive && $run->message)<br>@endif{{ $run->message }}</td>
                                <td>{{ $date($run->notified_at) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted">No recorded operations.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($history) {{ $history->links() }} @endif
                <p class="help-block">Run history begins when this module is installed. Existing archives remain visible in Backup archives.</p>
            @elseif($tab === 'settings')
                <div class="row">
                    <div class="col-md-6">
                        <h4>Scheduled operations</h4>
                        <table class="table table-bordered">
                            <tr><th>Full backup</th><td>Daily at 12:02 am</td></tr>
                            <tr><th>Retention cleanup</th><td>Monday at 12:01 am</td></tr>
                            <tr><th>Storage health check</th><td>Daily at 1:10 am</td></tr>
                            <tr><th>Run and alert monitor</th><td>Every 15 minutes</td></tr>
                            <tr><th>Timezone</th><td>{{ config('app.timezone') }}</td></tr>
                            <tr><th>Failure notifications</th><td>support@openhands.com.au</td></tr>
                            <tr><th>Destination disk</th><td>backup_spaces</td></tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <h4>Retention policy</h4>
                        <table class="table table-bordered">
                            @foreach([
                                'keep_all_backups_for_days' => ['All backups','days'],
                                'keep_daily_backups_for_days' => ['Daily','days'],
                                'keep_weekly_backups_for_weeks' => ['Weekly','weeks'],
                                'keep_monthly_backups_for_months' => ['Monthly','months'],
                                'keep_yearly_backups_for_years' => ['Yearly','years'],
                                'delete_oldest_backups_when_using_more_megabytes_than' => ['Cleanup threshold','MB'],
                            ] as $key => $setting)
                                <tr><th>{{ $setting[0] }}</th><td>{{ config('backup.cleanup.default_strategy.'.$key) }} {{ $setting[1] }}</td></tr>
                            @endforeach
                        </table>
                    </div>
                </div>
                <p class="help-block">The existing automated cleanup policy remains in force. No deletion or restoration actions are available here.</p>
            @endif
        </div>
    </div>
</div>
