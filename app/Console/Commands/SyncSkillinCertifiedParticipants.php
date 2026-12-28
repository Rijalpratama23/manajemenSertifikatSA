<?php

namespace App\Console\Commands;

use App\Services\SkillinCertificateSyncService;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SyncSkillinCertifiedParticipants extends Command
{
    protected $signature = 'skillin:sync-certified-participants';

    protected $description = 'Synchronize LMS Skillin programs and participants with issued certificates';

    public function handle(SkillinCertificateSyncService $syncService): int
    {
        try {
            $summary = $syncService->syncAll();
        } catch (ConnectionException|RuntimeException|ValidationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%d program, %d sertifikat, dan %d peserta Skillin berhasil disinkronkan.',
            $summary['programs'],
            $summary['certificates'],
            $summary['participants'],
        ));

        return self::SUCCESS;
    }
}
