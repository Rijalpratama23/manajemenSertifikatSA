<?php

namespace App\Services;

class CourseAssessmentCatalog
{
    public function templateForLevel(string $level): ?array
    {
        $levelKey = $this->normalizeLevel($level);

        foreach (config('course-assessments.levels', []) as $label => $templateKey) {
            if ($this->normalizeLevel((string) $label) === $levelKey) {
                return config('course-assessments.templates.'.$templateKey);
            }
        }

        return null;
    }

    public function normalizeLevel(string $level): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $level)));
    }

    public function templatesByLevel(): array
    {
        $levels = [];
        foreach (config('course-assessments.levels', []) as $label => $templateKey) {
            $levels[$label] = config('course-assessments.templates.'.$templateKey);
        }

        return $levels;
    }
}
