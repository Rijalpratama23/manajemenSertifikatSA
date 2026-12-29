<?php

namespace App\Services;

use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\SkillinCertificate;
use App\Models\SkillinProgram;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class SkillinCertificateSyncService
{
    private const PER_PAGE = 100;

    private const PROGRAMS_ENDPOINT = '/api/v1/certificate-management/skillin/programs';

    private const PARTICIPANTS_ENDPOINT = '/api/v1/certificate-management/skillin/certified-participants';

    public function __construct(private readonly SkillinLmsApiClient $lmsApiClient) {}

    public function syncAll(): array
    {
        $programResponse = $this->lmsApiClient->get(self::PROGRAMS_ENDPOINT);
        $programBody = $programResponse->json();
        if (
            ! is_array($programBody)
            || ($programBody['success'] ?? false) !== true
            || ! is_array($programBody['data'] ?? null)
        ) {
            throw new RuntimeException('LMS Skillin API returned an invalid programs response.');
        }

        $certificateType = JenisSertifikat::query()
            ->where('kode', 'SKILLIN')
            ->where('aktif', true)
            ->first(['id_jenis']);
        if (! $certificateType) {
            throw new RuntimeException('Jenis sertifikat aktif dengan kode SKILLIN belum tersedia.');
        }

        $programs = array_map(
            fn (mixed $program): array => $this->validateProgram($program),
            $programBody['data'],
        );
        DB::transaction(function () use ($programs): void {
            SkillinProgram::query()->update(['has_template' => false]);

            foreach ($programs as $program) {
                SkillinProgram::query()->updateOrCreate(
                    ['external_program_id' => $program['program_id']],
                    [
                        'name' => $program['program_name'],
                        'has_template' => true,
                        'synced_at' => now(),
                    ],
                );
            }
        });

        $cursor = null;
        $seenCursors = [];
        $certificateCount = 0;
        $participantIds = [];

        do {
            $query = ['per_page' => self::PER_PAGE];
            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }

            $response = $this->lmsApiClient->get(self::PARTICIPANTS_ENDPOINT, $query);
            $body = $response->json();
            if (
                ! is_array($body)
                || ($body['success'] ?? false) !== true
                || ! is_array($body['data'] ?? null)
                || ! is_array($body['pagination'] ?? null)
                || ! is_bool($body['pagination']['has_more_pages'] ?? null)
            ) {
                throw new RuntimeException('LMS Skillin API returned an invalid certified participants response.');
            }

            foreach ($body['data'] as $record) {
                $validated = $this->validateCertificateRecord($record);
                $this->syncCertificateRecord($validated, (int) $certificateType->id_jenis);
                $certificateCount++;
                $participantIds[$validated['student_id']] = true;
            }

            $nextCursor = $body['pagination']['next_cursor'] ?? null;
            if ($nextCursor !== null && (! is_string($nextCursor) || $nextCursor === '')) {
                throw new RuntimeException('LMS Skillin API returned an invalid pagination cursor.');
            }
            if ($body['pagination']['has_more_pages'] !== ($nextCursor !== null)) {
                throw new RuntimeException('LMS Skillin API returned inconsistent pagination metadata.');
            }
            if ($nextCursor !== null && isset($seenCursors[$nextCursor])) {
                throw new RuntimeException('LMS Skillin API repeated a pagination cursor.');
            }
            if ($nextCursor !== null) {
                $seenCursors[$nextCursor] = true;
            }

            $cursor = $nextCursor;
        } while ($cursor !== null);

        return [
            'programs' => count($programs),
            'certificates' => $certificateCount,
            'participants' => count($participantIds),
        ];
    }

    public function receiveCertificateWebhook(array $payload): bool
    {
        return DB::transaction(function () use ($payload): bool {
            $inserted = DB::table('skillin_certificate_webhook_events')->insertOrIgnore([
                'event_id' => $payload['event_id'],
                'event_type' => $payload['event'],
                'received_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $record = $this->validateCertificateRecord($payload['data']);
            $certificateType = JenisSertifikat::query()
                ->where('kode', 'SKILLIN')
                ->where('aktif', true)
                ->first(['id_jenis']);
            if (! $certificateType) {
                throw new RuntimeException('Jenis sertifikat aktif dengan kode SKILLIN belum tersedia.');
            }

            $program = SkillinProgram::query()->firstOrNew([
                'external_program_id' => $record['program_id'],
            ]);
            $program->name = $record['program_name'];
            $program->has_template = true;
            $program->synced_at = now();
            $program->save();

            $participant = Peserta::query()->updateOrCreate(
                ['lms_skillin_user_id' => $record['student_id']],
                [
                    'sumber' => 'skillin',
                    'status_sumber' => 'certificate_issued',
                    'nama' => $record['student_name'],
                    'email' => $record['email'],
                    'disinkronkan_pada' => now(),
                ],
            );
            $participant->jenisSertifikat()->syncWithoutDetaching([(int) $certificateType->id_jenis]);

            SkillinCertificate::query()->updateOrCreate(
                ['external_certificate_id' => $record['certificate_id']],
                [
                    'id_peserta' => $participant->getKey(),
                    'skillin_program_id' => $program->getKey(),
                    'issued_at' => $record['issued_at'],
                ],
            );

            return true;
        }, attempts: 3);
    }

    private function validateProgram(mixed $program): array
    {
        if (! is_array($program)) {
            throw new RuntimeException('LMS Skillin API returned an invalid program record.');
        }

        return Validator::make($program, [
            'program_id' => ['required', 'integer', 'min:1'],
            'program_name' => ['required', 'string', 'max:255'],
        ])->validate();
    }

    private function validateCertificateRecord(mixed $record): array
    {
        if (! is_array($record)) {
            throw new RuntimeException('LMS Skillin API returned an invalid participant record.');
        }

        return Validator::make($record, [
            'certificate_id' => ['required', 'integer', 'min:1'],
            'student_id' => ['required', 'integer', 'min:1'],
            'student_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'program_id' => ['required', 'integer', 'min:1'],
            'program_name' => ['required', 'string', 'max:255'],
            'issued_at' => ['required', 'date'],
        ])->validate();
    }

    private function syncCertificateRecord(array $record, int $certificateTypeId): void
    {
        DB::transaction(function () use ($record, $certificateTypeId): void {
            $program = SkillinProgram::query()->firstOrNew([
                'external_program_id' => $record['program_id'],
            ]);
            $program->name = $record['program_name'];
            $program->synced_at = now();
            if (! $program->exists) {
                $program->has_template = false;
            }
            $program->save();

            $participant = Peserta::query()->updateOrCreate(
                ['lms_skillin_user_id' => $record['student_id']],
                [
                    'sumber' => 'skillin',
                    'status_sumber' => 'certificate_issued',
                    'nama' => $record['student_name'],
                    'email' => $record['email'],
                    'disinkronkan_pada' => now(),
                ],
            );
            $participant->jenisSertifikat()->syncWithoutDetaching([$certificateTypeId]);

            SkillinCertificate::query()->updateOrCreate(
                ['external_certificate_id' => $record['certificate_id']],
                [
                    'id_peserta' => $participant->getKey(),
                    'skillin_program_id' => $program->getKey(),
                    'issued_at' => $record['issued_at'],
                ],
            );
        }, attempts: 3);
    }
}
