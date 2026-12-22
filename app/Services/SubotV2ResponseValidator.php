<?php

namespace App\Services;

use App\Support\SubotV2Timestamp;
use RuntimeException;

class SubotV2ResponseValidator
{
    public function validate(string $stream, array $body): void
    {
        if (($body['success'] ?? null) !== true) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }

        if (! is_array($body['meta'] ?? null) || ! is_array($body['data'] ?? null) || ! is_array($body['pagination'] ?? null)) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }

        $pagination = $body['pagination'];
        $perPage = $pagination['per_page'] ?? null;
        $returnedCount = $pagination['returned_count'] ?? null;
        $hasMore = $pagination['has_more_pages'] ?? null;
        $nextCursor = $pagination['next_cursor'] ?? null;

        if (! is_int($perPage) || $perPage < 1 || $perPage > 100) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        if (! is_int($returnedCount) || $returnedCount !== count($body['data']) || $returnedCount > $perPage) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        if (! is_bool($hasMore) || $hasMore !== ($nextCursor !== null)) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        if ($nextCursor !== null && (! is_string($nextCursor) || $nextCursor === '')) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }

        foreach ($body['data'] as $record) {
            if (! is_array($record)) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }

            match ($stream) {
                'students' => $this->validateStudent($record),
                'enrollments' => $this->validateEnrollment($record),
                'catalog/programs', 'catalog/levels', 'catalog/classes' => $this->validateCatalog($stream, $record),
                default => throw new RuntimeException('INVALID_API_RESPONSE'),
            };
        }
    }

    private function validateStudent(array $record): void
    {
        foreach (['student_id', 'source_pk', 'nama_lengkap', 'tl', 'tanggal_lahir', 'status_siswa', 'updated_at'] as $field) {
            if (! array_key_exists($field, $record)) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }
        }
        if (! preg_match('/^\d+$/D', (string) $record['source_pk'])) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        $this->validateNullableUtc($record['created_at'] ?? null);
        $this->validateNullableUtc($record['updated_at']);
        $this->validateDateOnly($record['tanggal_lahir']);
    }

    private function validateEnrollment(array $record): void
    {
        foreach ([
            'enrollment_id', 'enrollment_type', 'source_reference_id', 'student_id',
            'program_id', 'level_id', 'class_id', 'status', 'tanggal_mulai',
            'tanggal_berakhir', 'enrollment_updated_at', 'membership_updated_at',
            'subscription_updated_at', 'effective_updated_at',
        ] as $field) {
            if (! array_key_exists($field, $record)) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }
        }
        if (! in_array($record['enrollment_type'], ['individu', 'ekskul'], true)) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        foreach (['enrollment_id', 'source_reference_id', 'program_id'] as $field) {
            if (! preg_match('/^\d+$/D', (string) $record[$field])) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }
        }
        foreach (['level_id', 'class_id'] as $field) {
            if ($record[$field] !== null && ! preg_match('/^\d+$/D', (string) $record[$field])) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }
        }
        if ($record['enrollment_type'] === 'ekskul' && $record['class_id'] !== null) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        foreach ([
            'enrollment_updated_at',
            'membership_updated_at',
            'subscription_updated_at',
            'effective_updated_at',
        ] as $field) {
            $this->validateNullableUtc($record[$field]);
        }
        $this->validateDateOnly($record['tanggal_mulai']);
        $this->validateDateOnly($record['tanggal_berakhir']);
    }

    private function validateCatalog(string $stream, array $record): void
    {
        $idField = match ($stream) {
            'catalog/programs' => 'program_id',
            'catalog/levels' => 'level_id',
            'catalog/classes' => 'class_id',
        };

        foreach ([$idField, 'name', 'updated_at'] as $field) {
            if (! array_key_exists($field, $record)) {
                throw new RuntimeException('INVALID_API_RESPONSE');
            }
        }
        if ($stream === 'catalog/levels' && ! array_key_exists('program_id', $record)) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        if (! preg_match('/^\d+$/D', (string) $record[$idField])) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        if ($stream === 'catalog/levels' && ! preg_match('/^\d+$/D', (string) $record['program_id'])) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
        $this->validateNullableUtc($record['created_at'] ?? null);
        $this->validateNullableUtc($record['updated_at']);
    }

    private function validateNullableUtc(mixed $value): void
    {
        if ($value === null) {
            return;
        }
        if (! is_string($value) || SubotV2Timestamp::parseUtc($value) === null) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
    }

    private function validateDateOnly(mixed $value): void
    {
        if ($value === null) {
            return;
        }
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new RuntimeException('INVALID_API_RESPONSE');
        }
    }
}
