<?php

namespace App\Services\Backups;

// Messages on this exception are deliberately safe to display to web admins.
class BackupOperationException extends \RuntimeException {}
