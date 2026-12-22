<?php

namespace App\Console\Commands;

use App\Services\SubotV2SyncEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SubotV2Sync extends Command
{
    protected $signature = 'subot:v2-sync
        {--stream=* : Stream: programs, levels, classes, students, enrollments}
        {--apply : Apply writes; dry-run is the default}';

    protected $description = 'Synchronize Subot API V2 data mirror (explicit apply, default dry-run)';

    public function handle(SubotV2SyncEngine $engine): int
    {
        $streams = [];
        foreach ($this->option('stream') as $stream) {
            $streams[] = str_starts_with($stream, 'catalog/')
                ? $stream
                : match ($stream) {
                    'programs' => 'catalog/programs',
                    'levels' => 'catalog/levels',
                    'classes' => 'catalog/classes',
                    'students', 'enrollments' => $stream,
                    default => $stream,
                };
        }

        if (! $engine->mirrorSchemaAvailable()) {
            $this->error('Skema mirror Fase 2A belum tersedia. Dry-run dan apply dihentikan.');
            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        if ($apply && ! (bool) config('services.subot.v2_sync_enabled', false)) {
            $this->error('SUBOT_V2_SYNC_ENABLED tidak aktif. Jalankan tanpa --apply untuk dry-run.');
            return self::FAILURE;
        }

        if (! $apply) {
            $this->warn('Dry-run: tidak ada data mirror, peserta, checkpoint, atau sync run yang akan ditulis.');
        } else {
            $this->warn('Apply eksplisit: data mirror dan checkpoint dapat ditulis.');
        }

        try {
            $summary = $engine->sync($streams, $apply);
            foreach ($summary as $stream => $result) {
                $this->line(sprintf(
                    '%s: pages=%d received=%d upserted=%d flagged=%d mode=%s',
                    $stream,
                    $result['pages'] ?? 0,
                    $result['received'] ?? 0,
                    $result['upserted'] ?? 0,
                    $result['flagged'] ?? 0,
                    $result['mode'] ?? 'unknown'
                ));
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            $this->error($this->sanitizedMessage($exception));
            return self::FAILURE;
        }
    }

    private function sanitizedMessage(\Throwable $exception): string
    {
        $message = preg_replace('/\b(Bearer|Authorization|token|secret)\b[^,\s]*.?/i', '[REDACTED]', $exception->getMessage());
        return mb_substr((string) $message, 0, 500);
    }
}
