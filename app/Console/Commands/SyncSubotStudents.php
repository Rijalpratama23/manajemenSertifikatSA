<?php

namespace App\Console\Commands;

use App\Services\SubotStudentApiClient;
use App\Services\SubotStudentIntegrationService;
use Illuminate\Console\Command;

class SyncSubotStudents extends Command
{
    protected $signature = 'subot:sync-students';

    protected $description = 'Synchronize course participants from Subot';

    public function handle(
        SubotStudentApiClient $client,
        SubotStudentIntegrationService $integration,
    ): int
    {
        $syncedCount = $client->syncAll($integration);

        $this->info("{$syncedCount} data peserta Subot berhasil disinkronkan.");

        return self::SUCCESS;
    }
}
