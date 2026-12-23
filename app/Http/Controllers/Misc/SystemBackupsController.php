<?php

namespace App\Http\Controllers\Misc;

use App\Http\Controllers\Controller;
use App\Services\Backups\BackupArchives;
use Illuminate\Support\Facades\Log;

class SystemBackupsController extends Controller
{
    public function index(BackupArchives $archives)
    {
        $archives->authorise();

        return view('manage.backups.index');
    }

    public function download(string $archive, BackupArchives $archives)
    {
        $archives->authorise();
        abort_unless($archives->enabled(), 403);
        $path = $archives->path($archive);
        $disk = $archives->disk();
        abort_unless($disk->exists($path), 404);

        Log::info('System backup download requested', ['user_id' => auth()->id(), 'archive' => $archive]);

        return $disk->download($path, $archive, [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
