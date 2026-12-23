<?php

namespace App\Services;

use App\Models\Peserta;
use App\Models\SubotClass;
use App\Models\SubotEnrollment;
use App\Models\SubotLevel;
use App\Models\SubotProgram;
use App\Models\SubotReviewItem;
use App\Models\SubotSyncCheckpoint;
use App\Models\SubotSyncRun;
use App\Support\SubotV2Timestamp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class SubotV2SyncEngine
{
    private array $seenSourceNis = [];

    public const STREAMS = [
        'catalog/programs',
        'catalog/levels',
        'catalog/classes',
        'students',
        'enrollments',
    ];

    private const MIRROR_TABLES = [
        'subot_programs',
        'subot_levels',
        'subot_classes',
        'subot_enrollments',
        'subot_sync_runs',
        'subot_sync_checkpoints',
        'subot_review_items',
    ];

    public function __construct(
        private SubotV2ApiClient $apiClient
    ) {}

    public function sync(array $streams = [], bool $apply = false): array
    {
        $streams = $streams === [] ? self::STREAMS : $streams;
        foreach ($streams as $stream) {
            if (! in_array($stream, self::STREAMS, true)) {
                throw new RuntimeException("Stream V2 tidak dikenal: {$stream}");
            }
        }

        if (! $this->mirrorSchemaAvailable()) {
            throw new RuntimeException('Skema mirror Fase 2A belum tersedia. Jalankan migration HANYA setelah persetujuan operasional.');
        }

        $summary = [];
        foreach (self::STREAMS as $stream) {
            if (! in_array($stream, $streams, true)) {
                continue;
            }

            $summary[$stream] = $this->syncStream($stream, $apply);
        }

        return $summary;
    }

    public function mirrorSchemaAvailable(): bool
    {
        foreach (self::MIRROR_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    private function syncStream(string $stream, bool $apply): array
    {
        if (! $apply) {
            return $this->dryRunStream($stream);
        }

        $lock = Cache::lock('subot-v2-sync-'.$stream, 300);
        if (! $lock->get()) {
            throw new RuntimeException("Sinkronisasi stream {$stream} sedang berjalan.");
        }

        $run = null;
        $checkpoint = null;
        try {
            $checkpoint = SubotSyncCheckpoint::query()->firstOrCreate(
                ['source_system' => 'management_subot', 'stream' => $stream],
                ['active_cursor' => null, 'active_window_end' => null]
            );

            $windowStart = $checkpoint->last_committed_watermark
                ? CarbonImmutable::instance($checkpoint->last_committed_watermark)->subMinutes(5)
                : null;
            $cursor = $checkpoint->active_cursor;
            $windowEnd = $checkpoint->active_window_end
                ? CarbonImmutable::instance($checkpoint->active_window_end)
                : null;

            $run = SubotSyncRun::query()->create([
                'run_uuid' => (string) Str::uuid(),
                'source_system' => 'management_subot',
                'stream' => $stream,
                'mode' => $windowStart === null ? 'full_reconcile' : 'incremental',
                'status' => 'running',
                'window_start' => $windowStart,
                'window_end' => $windowEnd,
                'pages_processed' => 0,
                'records_received' => 0,
                'records_upserted' => 0,
                'records_flagged' => 0,
                'started_at' => CarbonImmutable::now('UTC'),
            ]);

            $checkpoint->update([
                'active_run_uuid' => $run->run_uuid,
                'active_cursor' => $cursor,
                'active_window_end' => $windowEnd,
            ]);

            $result = $this->processPages($stream, $apply, $run, $checkpoint, $windowStart, $windowEnd, $cursor);
            $run->update([
                'status' => 'completed',
                'finished_at' => CarbonImmutable::now('UTC'),
                'pages_processed' => $result['pages'],
                'records_received' => $result['received'],
                'records_upserted' => $result['upserted'],
                'records_flagged' => $result['flagged'],
            ]);

            $checkpoint->update([
                'last_committed_watermark' => $windowEnd ?? $result['window_end'] ?? CarbonImmutable::now('UTC')->subSeconds(10),
                'active_run_uuid' => null,
                'active_cursor' => null,
                'active_window_end' => null,
            ]);

            return $result;
        } catch (\Throwable $exception) {
            if ($run) {
                $run->update([
                    'status' => str_contains(strtolower($exception->getMessage()), 'cursor')
                        ? 'partial'
                        : 'failed',
                    'finished_at' => CarbonImmutable::now('UTC'),
                    'error_summary' => $this->sanitizedError($exception),
                ]);
            }
            if ($checkpoint) {
                $checkpoint->update([
                    'active_cursor' => null,
                    'active_window_end' => null,
                ]);
            }

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    private function dryRunStream(string $stream): array
    {
        $cursor = null;
        $seenCursors = [];
        $received = 0;
        $pages = 0;
        $windowEnd = null;

        do {
            $body = $this->apiClient->fetchPage($stream, 100, $cursor, null, null);
            $pages++;
            $received += count($body['data']);
            $windowEnd ??= $body['meta']['sync_window']['updated_until'] ?? null;

            $nextCursor = $body['pagination']['next_cursor'];
            if ($nextCursor !== null) {
                if (isset($seenCursors[$nextCursor])) {
                    throw new RuntimeException('INVALID_API_RESPONSE');
                }
                $seenCursors[$nextCursor] = true;
            }
            $cursor = $nextCursor;
        } while ($cursor !== null);

        return [
            'mode' => 'dry-run',
            'pages' => $pages,
            'received' => $received,
            'upserted' => 0,
            'flagged' => 0,
            'window_end' => $windowEnd,
        ];
    }

    private function processPages(
        string $stream,
        bool $apply,
        SubotSyncRun $run,
        SubotSyncCheckpoint $checkpoint,
        ?CarbonImmutable $windowStart,
        ?CarbonImmutable $windowEnd,
        ?string $cursor
    ): array {
        $this->seenSourceNis = [];
        $seenCursors = [];
        $pages = 0;
        $received = 0;
        $upserted = 0;
        $flagged = 0;
        $since = $windowStart?->format('Y-m-d\TH:i:s\Z');
        $until = $windowEnd?->format('Y-m-d\TH:i:s\Z');

        do {
            try {
                $body = $this->apiClient->fetchPage($stream, 100, $cursor, $since, $until);
            } catch (\Throwable $exception) {
                throw new RuntimeException('INVALID_API_RESPONSE: '.$this->sanitizedError($exception), 0, $exception);
            }

            $pages++;
            $received += count($body['data']);
            $until ??= $body['meta']['sync_window']['updated_until'] ?? null;
            $windowEnd ??= SubotV2Timestamp::parseUtc($until);

            DB::transaction(function () use (
                $stream,
                $body,
                $run,
                &$upserted,
                &$flagged
            ): void {
                foreach ($body['data'] as $record) {
                    $result = match ($stream) {
                        'catalog/programs', 'catalog/levels', 'catalog/classes' => $this->syncCatalogRecord($stream, $record, $run),
                        'students' => $this->syncStudentRecord($record, $run),
                        'enrollments' => $this->syncEnrollmentRecord($record, $run),
                    };

                    if (($result['upserted'] ?? false) === true) {
                        $upserted++;
                    }
                    if (($result['flagged'] ?? false) === true) {
                        $flagged++;
                    }
                }
            }, 3);

            $nextCursor = $body['pagination']['next_cursor'];
            if ($nextCursor !== null) {
                if (isset($seenCursors[$nextCursor])) {
                    throw new RuntimeException('INVALID_API_RESPONSE');
                }
                $seenCursors[$nextCursor] = true;
            }

            $cursor = $nextCursor;
            $checkpoint->update([
                'active_cursor' => $cursor,
                'active_window_end' => $windowEnd,
            ]);
        } while ($cursor !== null);

        return [
            'mode' => 'apply',
            'pages' => $pages,
            'received' => $received,
            'upserted' => $upserted,
            'flagged' => $flagged,
            'window_end' => $windowEnd,
        ];
    }

    private function syncCatalogRecord(string $stream, array $record, SubotSyncRun $run): array
    {
        [$model, $uniqueField, $externalId, $name, $sourceTimestamp] = match ($stream) {
            'catalog/programs' => [SubotProgram::class, 'external_program_id', $record['program_id'], $record['name'], SubotV2Timestamp::parseUtc($record['updated_at'])],
            'catalog/levels' => [SubotLevel::class, 'external_level_id', $record['level_id'], $record['name'], SubotV2Timestamp::parseUtc($record['updated_at'])],
            'catalog/classes' => [SubotClass::class, 'external_class_id', $record['class_id'], $record['name'], SubotV2Timestamp::parseUtc($record['updated_at'])],
        };

        $attributes = ['source_system' => 'management_subot', $uniqueField => (string) $externalId];
        $modelRecord = $model::query()->where($attributes)->first();

        $payload = [
            'source_system' => 'management_subot',
            $uniqueField => (string) $externalId,
            'name' => $name,
            'sumber_diubah_pada' => SubotV2Timestamp::formatUtc($sourceTimestamp),
        ];
        if ($stream === 'catalog/levels') {
            $payload['external_program_id'] = (string) $record['program_id'];
        }

        $hash = SubotV2Timestamp::hashJson($payload);
        if ($modelRecord) {
            $targetTimestamp = $modelRecord->sumber_diubah_pada;
            $targetHash = SubotV2Timestamp::hashJson([
                'source_system' => $modelRecord->source_system,
                $uniqueField => (string) $modelRecord->{$uniqueField},
                'name' => $modelRecord->name,
                'sumber_diubah_pada' => $targetTimestamp?->format('Y-m-d\TH:i:s\Z'),
            ]);
            $isNewerOrEqual = $sourceTimestamp === null
                || $targetTimestamp === null
                || $sourceTimestamp->greaterThanOrEqualTo($targetTimestamp);

            if (! $isNewerOrEqual || $targetHash === $hash) {
                return ['upserted' => false, 'flagged' => false];
            }
        }

        $model::query()->updateOrCreate($attributes, $payload);
        return ['upserted' => true, 'flagged' => false];
    }

    private function syncStudentRecord(array $record, SubotSyncRun $run): array
    {
        $studentId = (string) ($record['student_id'] ?? '');
        if (! Str::isUuid($studentId)) {
            $this->review($run, 'EXTERNAL_ID_MISSING_OR_INVALID', 'warning', 'student', $studentId ?: null, null);
            return ['upserted' => false, 'flagged' => true];
        }

        $name = $record['nama_lengkap'] ?? null;
        $birthplace = $record['tl'] ?? null;
        if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 150) {
            $this->review(
                $run,
                'NAME_EXCEEDS_TARGET_LENGTH',
                'warning',
                'student',
                $studentId,
                [
                    'actual_length' => mb_strlen((string) $name),
                    'max_allowed_length' => 150,
                ]
            );
            return ['upserted' => false, 'flagged' => true];
        }
        if ($birthplace !== null && mb_strlen((string) $birthplace) > 100) {
            $this->review(
                $run,
                'BIRTHPLACE_EXCEEDS_TARGET_LENGTH',
                'warning',
                'student',
                $studentId,
                [
                    'actual_length' => mb_strlen((string) $birthplace),
                    'max_allowed_length' => 100,
                ]
            );
            return ['upserted' => false, 'flagged' => true];
        }

        $participant = Peserta::query()->where('id_eksternal', $studentId)->first();
        $nis = $record['nis'] ?? null;
        if ($nis !== null && $nis !== '') {
            if (isset($this->seenSourceNis[(string) $nis])) {
                $this->review($run, 'DUPLICATE_NIS_IN_SOURCE', 'warning', 'student', $studentId, [
                    'nis' => null,
                ]);
                $nis = null;
            } else {
                $this->seenSourceNis[(string) $nis] = true;
            }
        }
        if ($nis !== null && $nis !== '') {
            $conflict = Peserta::query()
                ->where('nis', $nis)
                ->where(function ($query) use ($studentId, $participant): void {
                    $query->whereNull('id_eksternal');
                    if ($participant) {
                        $query->orWhere('id_eksternal', '!=', $studentId);
                    }
                })
                ->first();
            if ($conflict) {
                $this->review($run, 'NIS_TARGET_UNIQUE_CONFLICT', 'error', 'student', $studentId, null);
                $nis = null;
            }
        }

        $sourceTimestamp = SubotV2Timestamp::parseUtc($record['updated_at'] ?? null);
        if ($participant && $participant->sumber_diubah_pada !== null && $sourceTimestamp !== null) {
            if ($sourceTimestamp->lessThan(CarbonImmutable::instance($participant->sumber_diubah_pada))) {
                return ['upserted' => false, 'flagged' => false];
            }
        }

        $attributes = [
            'nama' => $name,
            'tempat_lahir' => $birthplace,
            'tanggal_lahir' => $record['tanggal_lahir'] ?? null,
            'status_sumber' => $record['status_siswa_raw'] ?? $record['status_siswa'] ?? null,
            'terdaftar_kursus' => true,
            'sumber' => 'subot',
            'id_eksternal' => $studentId,
            'sumber_diubah_pada' => $sourceTimestamp,
            'disinkronkan_pada' => CarbonImmutable::now('UTC'),
        ];
        if ($nis !== null) {
            $attributes['nis'] = $nis;
        }

        $participant ??= new Peserta();
        foreach ($attributes as $key => $value) {
            $participant->{$key} = $value;
        }
        $participant->save();

        return ['upserted' => true, 'flagged' => false];
    }

    private function syncEnrollmentRecord(array $record, SubotSyncRun $run): array
    {
        $studentId = (string) ($record['student_id'] ?? '');
        $participant = Peserta::query()->where('id_eksternal', $studentId)->first();
        if (! $participant) {
            $this->review($run, 'ENROLLMENT_STUDENT_NOT_FOUND', 'warning', 'enrollment', $studentId, [
                'enrollment_type' => $record['enrollment_type'] ?? null,
                'external_enrollment_id' => $record['enrollment_id'] ?? null,
            ]);
            return ['upserted' => false, 'flagged' => true];
        }

        $relationValid = $this->validateEnrollmentRelation($record);
        if (! $relationValid) {
            $this->review($run, 'INVALID_CATALOG_RELATION', 'error', 'enrollment', $studentId, [
                'enrollment_type' => $record['enrollment_type'] ?? null,
                'external_enrollment_id' => $record['enrollment_id'] ?? null,
                'program_id' => $record['program_id'] ?? null,
                'level_id' => $record['level_id'] ?? null,
                'class_id' => $record['class_id'] ?? null,
            ]);
        }

        $effective = SubotV2Timestamp::parseUtc($record['effective_updated_at'] ?? null);
        $attributes = [
            'source_system' => 'management_subot',
            'id_peserta' => $participant->id_peserta,
            'student_external_id' => $studentId,
            'enrollment_type' => $record['enrollment_type'],
            'external_enrollment_id' => (string) $record['enrollment_id'],
            'source_reference_id' => (string) $record['source_reference_id'],
            'external_program_id' => (string) $record['program_id'],
            'external_level_id' => $record['level_id'] === null ? null : (string) $record['level_id'],
            'external_class_id' => $record['enrollment_type'] === 'ekskul'
                ? null
                : ($record['class_id'] === null ? null : (string) $record['class_id']),
            'status_sumber' => mb_strtolower((string) $record['status']),
            'tanggal_mulai' => SubotV2Timestamp::dateOnly($record['tanggal_mulai'] ?? null),
            'tanggal_berakhir' => SubotV2Timestamp::dateOnly($record['tanggal_berakhir'] ?? null),
            'enrollment_updated_at' => SubotV2Timestamp::parseUtc($record['enrollment_updated_at'] ?? null),
            'membership_updated_at' => SubotV2Timestamp::parseUtc($record['membership_updated_at'] ?? null),
            'subscription_updated_at' => SubotV2Timestamp::parseUtc($record['subscription_updated_at'] ?? null),
            'sumber_diubah_pada' => $effective,
            'relation_valid' => $relationValid,
            'content_hash' => SubotV2Timestamp::hashJson($record),
            'disinkronkan_pada' => CarbonImmutable::now('UTC'),
        ];

        $existing = SubotEnrollment::query()->where([
            'source_system' => 'management_subot',
            'enrollment_type' => $record['enrollment_type'],
            'external_enrollment_id' => (string) $record['enrollment_id'],
        ])->first();

        if ($existing && $existing->sumber_diubah_pada !== null && $effective !== null) {
            if ($effective->lessThan(CarbonImmutable::instance($existing->sumber_diubah_pada))) {
                return ['upserted' => false, 'flagged' => false];
            }
        }

        $existing
            ? $existing->update($attributes)
            : SubotEnrollment::query()->create($attributes);

        return ['upserted' => true, 'flagged' => ! $relationValid];
    }

    private function validateEnrollmentRelation(array $record): bool
    {
        $programId = $record['program_id'] ?? null;
        if ($programId === null || ! SubotProgram::query()->where([
            'source_system' => 'management_subot',
            'external_program_id' => (string) $programId,
        ])->exists()) {
            return false;
        }

        $levelId = $record['level_id'] ?? null;
        if ($levelId !== null) {
            $level = SubotLevel::query()->where([
                'source_system' => 'management_subot',
                'external_level_id' => (string) $levelId,
            ])->first();
            if (! $level || (string) $level->external_program_id !== (string) $programId) {
                return false;
            }
        }

        if (($record['enrollment_type'] ?? null) === 'individu') {
            $classId = $record['class_id'] ?? null;
            if ($classId !== null && ! SubotClass::query()->where([
                'source_system' => 'management_subot',
                'external_class_id' => (string) $classId,
            ])->exists()) {
                return false;
            }
        }

        return true;
    }

    private function review(
        SubotSyncRun $run,
        string $issueCode,
        string $severity,
        string $entityType,
        ?string $externalEntityId,
        ?array $metadata
    ): void {
        $existing = SubotReviewItem::query()->where([
            'source_system' => 'management_subot',
            'sync_run_id' => $run->id,
            'stream' => $run->stream,
            'issue_code' => $issueCode,
            'entity_type' => $entityType,
            'external_entity_id' => $externalEntityId,
        ])->first();

        $now = CarbonImmutable::now('UTC');
        if ($existing) {
            $existing->increment('occurrence_count');
            $existing->update([
                'last_seen_at' => $now,
                'metadata_json' => $metadata,
            ]);
            return;
        }

        SubotReviewItem::query()->create([
            'source_system' => 'management_subot',
            'sync_run_id' => $run->id,
            'stream' => $run->stream,
            'issue_code' => $issueCode,
            'severity' => $severity,
            'entity_type' => $entityType,
            'external_entity_id' => $externalEntityId,
            'metadata_json' => $metadata,
            'status' => 'open',
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'occurrence_count' => 1,
        ]);
    }

    private function sanitizedError(\Throwable $exception): string
    {
        $message = preg_replace('/\b(Bearer|Authorization|token|secret)\b[^,\s]*.?/i', '[REDACTED]', $exception->getMessage());
        return mb_substr((string) $message, 0, 500);
    }
}
