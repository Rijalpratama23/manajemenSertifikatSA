<?php

namespace App\Console\Commands;

use App\Services\CourseParticipantSyncService;
use App\Services\SubotStudentApiClient;
use App\Services\SubotStudentIntegrationService;
use Illuminate\Console\Command;

class SyncSubotStudents extends Command
{
    protected $signature = 'subot:sync-students';

    protected $description = 'Synchronize course participants from Subot and local course records';

    public function handle(
        CourseParticipantSyncService $courseParticipantSync,
        SubotStudentApiClient $client,
        SubotStudentIntegrationService $integration,
    ): int
    {
        $courseSyncedCount = $courseParticipantSync->sync();
        $syncedCount = $client->syncAll($integration);

        $this->info("{$syncedCount} data peserta Subot berhasil disinkronkan.");
        $this->info("{$courseSyncedCount} data peserta kursus lokal berhasil disinkronkan.");

        return self::SUCCESS;
    }
}
