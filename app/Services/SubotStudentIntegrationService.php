<?php

namespace App\Services;

use App\Models\JenisSertifikat;
use App\Models\Peserta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class SubotStudentIntegrationService
{
    private const COURSE_TYPE_CODES = ['KURSUS', '34'];

    public function receiveWebhook(array $payload): bool
    {
        return DB::transaction(function () use ($payload): bool {
            $inserted = DB::table('subot_webhook_events')->insertOrIgnore([
                'event_id' => $payload['event_id'],
                'event_type' => $payload['event'],
                'received_at' => now(),
            ]);

            if ($inserted === 0) {
                return false;
            }

            $data = $payload['data'];
            $sourceTimestamp = Carbon::parse($payload['occurred_at']);

            match ($payload['event']) {
                'student.registered' => $this->registerStudent($data, $sourceTimestamp),
                'student.updated', 'student.status_changed' => $this->updateStudent($data, $sourceTimestamp),
                'student.deleted' => $this->deleteStudent($data, $sourceTimestamp),
            };

            return true;
        }, attempts: 3);
    }

    public function syncStudent(array $student): void
    {
        $student = $this->normalizeNis($student);

        Validator::make($student, [
            'student_id' => ['required', 'uuid'],
            'nis' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/D'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'tl' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'status_siswa' => ['nullable', 'string', 'max:50'],
            'updated_at' => ['required', 'date'],
            'courses' => ['required', 'array'],
            'courses.*.type' => ['required', 'in:individu,ekskul'],
            'courses.*.status' => ['nullable', 'string', 'max:50'],
        ])->validate();

        DB::transaction(function () use ($student): void {
            $sourceTimestamp = Carbon::parse($student['updated_at']);
            $participant = $this->upsertParticipant($student, $sourceTimestamp);
            $participant->terdaftar_kursus = $this->hasEligibleCourse($student['courses']);
            $participant->disinkronkan_pada = now();
            $participant->save();
            $this->syncCourseType($participant);
        }, attempts: 3);
    }

    private function registerStudent(array $data, Carbon $sourceTimestamp): void
    {
        $data = $this->normalizeNis($data);

        Validator::make($data, [
            'student_id' => ['required', 'uuid'],
            'nis' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/D'],
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'tl' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date'],
            'status_siswa' => ['nullable', 'string', 'max:50'],
            'course' => ['required', 'array'],
            'course.type' => ['required', 'in:individu,ekskul'],
            'course.id' => ['required', 'string', 'max:100'],
        ])->validate();

        $participant = $this->upsertParticipant($data, $sourceTimestamp);
        if ($this->isStale($participant, $sourceTimestamp)) {
            return;
        }

        $participant->terdaftar_kursus = true;
        $participant->disinkronkan_pada = now();
        $participant->save();
        $this->syncCourseType($participant);
    }

    private function updateStudent(array $data, Carbon $sourceTimestamp): void
    {
        $data = $this->normalizeNis($data);

        Validator::make($data, [
            'student_id' => ['required', 'uuid'],
            'nis' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^\d+$/D'],
            'nama_lengkap' => ['sometimes', 'required', 'string', 'max:150'],
            'tl' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['sometimes', 'nullable', 'date'],
            'status_siswa' => ['sometimes', 'nullable', 'string', 'max:50'],
        ])->validate();

        $participant = Peserta::query()
            ->where('id_eksternal', $data['student_id'])
            ->lockForUpdate()
            ->first();

        if (! $participant) {
            return;
        }
        if ($this->isStale($participant, $sourceTimestamp)) {
            return;
        }

        $this->fillSourceAttributes($participant, $data);
        $participant->disinkronkan_pada = now();
        $participant->sumber_diubah_pada = $sourceTimestamp;
        $participant->save();
    }

    private function deleteStudent(array $data, Carbon $sourceTimestamp): void
    {
        Validator::make($data, [
            'student_id' => ['required', 'uuid'],
        ])->validate();

        $participant = Peserta::query()
            ->where('id_eksternal', $data['student_id'])
            ->lockForUpdate()
            ->first();

        if (! $participant) {
            return;
        }
        if ($this->isStale($participant, $sourceTimestamp)) {
            return;
        }

        $participant->status_sumber = 'deleted';
        $participant->terdaftar_kursus = false;
        $participant->disinkronkan_pada = now();
        $participant->sumber_diubah_pada = $sourceTimestamp;
        $participant->save();
        $this->syncCourseType($participant);
    }

    private function upsertParticipant(array $data, Carbon $sourceTimestamp): Peserta
    {
        $participant = Peserta::query()
            ->where('id_eksternal', $data['student_id'])
            ->lockForUpdate()
            ->first();

        if (! $participant && ! empty($data['nis'])) {
            $participant = Peserta::query()
                ->where('nis', $data['nis'])
                ->lockForUpdate()
                ->first();

            if ($participant && $participant->id_eksternal !== null) {
                logger()->warning('NIS Subot sudah terhubung ke peserta lain; peserta baru akan disimpan tanpa NIS.');
                $participant = null;
                $data['nis'] = null;
            }
        }

        if ($participant && $this->isStale($participant, $sourceTimestamp)) {
            return $participant;
        }

        $participant ??= new Peserta();
        $this->fillSourceAttributes($participant, $data);
        $participant->id_eksternal = $data['student_id'];
        $participant->sumber = 'subot';
        $participant->status_sumber = $data['status_siswa'] ?? $participant->status_sumber;
        $participant->sumber_diubah_pada = $sourceTimestamp;
        $participant->save();

        return $participant;
    }

    private function fillSourceAttributes(Peserta $participant, array $data): void
    {
        foreach ([
            'nis' => 'nis',
            'nama_lengkap' => 'nama',
            'tl' => 'tempat_lahir',
            'tanggal_lahir' => 'tanggal_lahir',
        ] as $source => $target) {
            if (array_key_exists($source, $data)) {
                if (
                    $source === 'nama_lengkap'
                    && $participant->exists
                    && $participant->sertifikat()->exists()
                ) {
                    continue;
                }

                $value = $data[$source];
                if (
                    $source === 'nis'
                    && $value !== null
                    && $value !== ''
                    && Peserta::query()
                        ->where('nis', $value)
                        ->when(
                            $participant->exists,
                            fn ($query) => $query->where('id_peserta', '!=', $participant->getKey()),
                        )
                        ->exists()
                ) {
                    logger()->warning('NIS Subot sudah terhubung ke peserta lain; NIS tidak diperbarui.');
                    $value = null;
                }

                $participant->{$target} = $value;
            }
        }

        if (array_key_exists('status_siswa', $data)) {
            $participant->status_sumber = $data['status_siswa'];
        }
    }

    private function normalizeNis(array $data): array
    {
        if (isset($data['nis']) && is_string($data['nis'])) {
            $nis = trim($data['nis']);
            $data['nis'] = $nis === '' ? null : $nis;
        }

        return $data;
    }

    private function isStale(Peserta $participant, Carbon $sourceTimestamp): bool
    {
        return $participant->sumber_diubah_pada !== null
            && $participant->sumber_diubah_pada->greaterThan($sourceTimestamp);
    }

    private function hasEligibleCourse(array $courses): bool
    {
        foreach ($courses as $course) {
            if (
                in_array($course['type'] ?? null, ['individu', 'ekskul'], true)
                && ! in_array(mb_strtolower(trim((string) ($course['status'] ?? ''))), [
                    'dibatalkan',
                    'cancelled',
                    'canceled',
                ], true)
            ) {
                return true;
            }
        }

        return false;
    }

    private function syncCourseType(Peserta $participant): void
    {
        $courseTypeIds = JenisSertifikat::query()
            ->whereIn('kode', self::COURSE_TYPE_CODES)
            ->pluck('id_jenis')
            ->all();

        if ($courseTypeIds === []) {
            throw new RuntimeException('Jenis sertifikat Kursus belum tersedia. Jalankan seeder jenis sertifikat.');
        }

        if ($participant->terdaftar_kursus) {
            $participant->jenisSertifikat()->syncWithoutDetaching($courseTypeIds);
            return;
        }

        $participant->jenisSertifikat()->detach($courseTypeIds);
    }
}
