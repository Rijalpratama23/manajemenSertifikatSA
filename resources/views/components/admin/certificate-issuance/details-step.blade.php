@props([
    'reissueCertificate' => null,
    'issuanceFieldsByType' => [],
    'courseTrainers' => [],
    'courseAssessmentTemplates' => [],
])

@php
    $reissueAssessmentCriteria = collect($reissueCertificate?->data_pendukung['assessment']['criteria'] ?? []);
    $reissueAssessmentLevel = mb_strtolower(trim((string) preg_replace(
        '/\s+/u',
        ' ',
        $reissueCertificate?->data_pendukung['assessment']['level']
            ?? $reissueCertificate?->data_pendukung['level']
            ?? '',
    )));
    $hasOldAssessmentRows = session()->hasOldInput('assessment_items_present');
@endphp

<section class="certificate-issuance-step certificate-issuance-details">
    <h2><span>3</span> Periode</h2>
    <div class="certificate-issuance-fields-grid certificate-issuance-period-fields">
        <label class="certificate-issuance-field">
            <span>Periode mulai <b>*</b></span>
            <input type="date" name="periode_mulai" value="{{ old('periode_mulai', $reissueCertificate?->periode_mulai?->toDateString()) }}" required data-issuance-start>
            @error('periode_mulai') <small class="field-error">{{ $message }}</small> @enderror
        </label>
        <label class="certificate-issuance-field">
            <span>Periode selesai <b>*</b></span>
            <input type="date" name="periode_selesai" value="{{ old('periode_selesai', $reissueCertificate?->periode_selesai?->toDateString()) }}" required data-issuance-end>
            @error('periode_selesai') <small class="field-error">{{ $message }}</small> @enderror
        </label>
    </div>
</section>

<section class="certificate-issuance-step certificate-issuance-support">
    <h2><span>4</span> Data pendukung</h2>
    @foreach ($issuanceFieldsByType as $typeCode => $schema)
        <fieldset
            class="certificate-issuance-type-fields"
            data-issuance-type-fields="{{ $typeCode }}"
            data-course-certificate="{{ ($schema['course_certificate'] ?? false) ? 'true' : 'false' }}"
            disabled
            hidden
        >
            <legend class="visually-hidden">{{ $schema['title'] }}</legend>
            <h3>{{ $schema['title'] }}</h3>
            <div class="certificate-issuance-fields-grid">
                @foreach ($schema['fields'] as $field)
                    @php
                        $reissueValue = isset($field['column'])
                            ? $reissueCertificate?->{$field['column']}
                            : ($reissueCertificate?->data_pendukung[$field['key']] ?? '');
                        $defaultValue = ($field['type'] ?? null) === 'date'
                            ? ($reissueCertificate?->tanggal_terbit?->toDateString() ?? now()->toDateString())
                            : '';
                        $fieldValue = old('data_pendukung.'.$field['key'], $reissueValue ?: $defaultValue);
                        $fieldMax = $field['max'] ?? 150;
                    @endphp
                    <label class="certificate-issuance-field">
                        <span>{{ $field['label'] }} @if ($field['required']) <b>*</b> @endif</span>
                        @if (($field['type'] ?? null) === 'date')
                            <input
                                type="date"
                                name="data_pendukung[{{ $field['key'] }}]"
                                value="{{ $fieldValue }}"
                                @required($field['required'])
                                data-support-input
                                data-support-key="{{ $field['key'] }}"
                                data-support-label="{{ $field['label'] }}"
                                data-support-column="{{ $field['column'] ?? '' }}"
                            >
                        @elseif (! empty($field['options']))
                            <select
                                name="data_pendukung[{{ $field['key'] }}]"
                                @required($field['required'])
                                data-support-input
                                data-support-key="{{ $field['key'] }}"
                                data-support-label="{{ $field['label'] }}"
                                data-support-column="{{ $field['column'] ?? '' }}"
                            >
                                <option value="">Pilih {{ strtolower($field['label']) }}</option>
                                @foreach ($field['options'] as $option)
                                    <option value="{{ $option }}" @selected((string) $fieldValue === (string) $option)>
                                        {{ $option }}
                                    </option>
                                @endforeach
                            </select>
                        @else
                            <input
                                type="text"
                                name="data_pendukung[{{ $field['key'] }}]"
                                maxlength="{{ $fieldMax }}"
                                value="{{ $fieldValue }}"
                                placeholder="{{ $field['placeholder'] }}"
                                @required($field['required'])
                                data-support-input
                                data-support-key="{{ $field['key'] }}"
                                data-support-label="{{ $field['label'] }}"
                                data-support-column="{{ $field['column'] ?? '' }}"
                            >
                        @endif
                        @if ($errors->has('data_pendukung.'.$field['key']))
                            <small class="field-error">{{ $errors->first('data_pendukung.'.$field['key']) }}</small>
                        @endif
                    </label>
                @endforeach
            </div>
            @if ($schema['course_certificate'] ?? false)
                <label class="certificate-issuance-field">
                    <span>Trainer <b>*</b></span>
                    <select name="trainer_id" required data-course-trainer>
                        <option value="">
                            {{ count($courseTrainers) === 0 ? 'Tanda tangan trainer belum tersedia' : 'Pilih trainer' }}
                        </option>
                        @foreach ($courseTrainers as $trainer)
                            <option
                                value="{{ $trainer['id'] }}"
                                @selected((string) old('trainer_id', $reissueCertificate?->data_pendukung['trainer']['id'] ?? '') === (string) $trainer['id'])
                            >{{ $trainer['nama'] }}</option>
                        @endforeach
                    </select>
                    @if (count($courseTrainers) === 0)
                        <small class="field-error" role="status">
                            Belum ada trainer dengan tanda tangan JPG/PNG yang dapat diakses dari Manajemen Subot.
                            Periksa atau unggah tanda tangan trainer, lalu muat ulang halaman.
                        </small>
                    @endif
                    @error('trainer_id') <small class="field-error">{{ $message }}</small> @enderror
                </label>

                <div class="certificate-course-assessments" data-course-assessments>
                    @foreach ($courseAssessmentTemplates as $level => $assessment)
                        @php
                            $normalizedLevel = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $level)));
                            if ($hasOldAssessmentRows) {
                                $assessmentRows = collect(old('assessment_items', []));
                            } elseif (
                                $reissueCertificate
                                && $reissueAssessmentLevel === $normalizedLevel
                                && $reissueAssessmentCriteria->isNotEmpty()
                            ) {
                                $assessmentRows = $reissueAssessmentCriteria->map(fn (array $criterion) => [
                                    'label' => $criterion['label'] ?? '',
                                    'grade' => $criterion['grade'] ?? '',
                                ])->values();
                            } else {
                                $assessmentRows = collect($assessment['criteria'])
                                    ->map(fn (string $label) => ['label' => $label, 'grade' => ''])
                                    ->values();
                            }
                            $assessmentRows = $assessmentRows->map(
                                fn ($criterion) => is_array($criterion) ? $criterion : [],
                            );
                        @endphp
                        <fieldset
                            class="certificate-course-assessment"
                            data-assessment-level="{{ $normalizedLevel }}"
                            disabled
                            hidden
                        >
                            <legend>{{ $assessment['title'] }} — Daftar Nilai</legend>
                            <input type="hidden" name="assessment_items_present" value="1">
                            <div class="certificate-course-assessment-actions">
                                <button type="button" class="certificate-course-assessment-add" data-assessment-add>
                                    + Tambah poin penilaian
                                </button>
                            </div>
                            <div class="certificate-course-assessment-table-wrap">
                                <table class="certificate-course-assessment-table">
                                    <thead>
                                        <tr>
                                            <th>Point Penilaian</th>
                                            <th>Nilai</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($assessmentRows as $itemIndex => $criterion)
                                            @php
                                                $criterionLabel = is_scalar($criterion['label'] ?? null)
                                                    ? (string) $criterion['label']
                                                    : '';
                                                $criterionGrade = is_scalar($criterion['grade'] ?? null)
                                                    ? (string) $criterion['grade']
                                                    : '';
                                                $editLabel = $criterionLabel === ''
                                                    || $errors->has('assessment_items.'.$itemIndex.'.label');
                                            @endphp
                                            <tr data-assessment-row data-assessment-row-index="{{ $itemIndex }}">
                                                <td>
                                                    <div class="certificate-course-assessment-point">
                                                        <div class="certificate-course-assessment-label-editor">
                                                            <span data-assessment-label-display @if ($editLabel) hidden @endif>{{ $criterionLabel }}</span>
                                                            <input
                                                                type="text"
                                                                name="assessment_items[{{ $itemIndex }}][label]"
                                                                maxlength="100"
                                                                value="{{ $criterionLabel }}"
                                                                placeholder="Nama poin penilaian"
                                                                data-assessment-label
                                                                @if (! $editLabel) hidden @else required @endif
                                                            >
                                                            <button type="button" data-assessment-label-save @if (! $editLabel) hidden @endif>Simpan</button>
                                                        </div>
                                                        @if ($errors->has('assessment_items.'.$itemIndex.'.label'))
                                                            <small class="field-error">{{ $errors->first('assessment_items.'.$itemIndex.'.label') }}</small>
                                                        @endif
                                                        <div class="certificate-course-assessment-row-actions">
                                                            <button
                                                                type="button"
                                                                class="certificate-course-assessment-menu-toggle"
                                                                aria-label="Opsi {{ $criterionLabel ?: 'poin penilaian' }}"
                                                                aria-expanded="false"
                                                                data-assessment-menu-toggle
                                                            >
                                                                <svg viewBox="0 0 24 24" aria-hidden="true">
                                                                    <circle cx="12" cy="5" r="1.7"></circle>
                                                                    <circle cx="12" cy="12" r="1.7"></circle>
                                                                    <circle cx="12" cy="19" r="1.7"></circle>
                                                                </svg>
                                                            </button>
                                                            <div class="certificate-course-assessment-menu" data-assessment-menu>
                                                                <button type="button" data-assessment-edit>Edit</button>
                                                                <button type="button" data-assessment-delete>Hapus</button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td>
                                                    <select
                                                        name="assessment_items[{{ $itemIndex }}][grade]"
                                                        required
                                                        data-assessment-grade
                                                    >
                                                        <option value="">Pilih nilai</option>
                                                        @foreach (config('course-assessments.grades', []) as $grade => $description)
                                                            <option
                                                                value="{{ $grade }}"
                                                                @selected($criterionGrade === (string) $grade)
                                                            >{{ $grade }} — {{ $description }}</option>
                                                        @endforeach
                                                    </select>
                                                    @if ($errors->has('assessment_items.'.$itemIndex.'.grade'))
                                                        <small class="field-error">{{ $errors->first('assessment_items.'.$itemIndex.'.grade') }}</small>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <template data-assessment-custom-row-template>
                                <tr data-assessment-row data-assessment-row-index="__INDEX__">
                                    <td>
                                        <div class="certificate-course-assessment-point">
                                            <div class="certificate-course-assessment-label-editor">
                                                <span data-assessment-label-display hidden></span>
                                                <input
                                                    type="text"
                                                    name="assessment_items[__INDEX__][label]"
                                                    maxlength="100"
                                                    placeholder="Nama poin penilaian"
                                                    data-assessment-label
                                                    required
                                                >
                                                <button type="button" data-assessment-label-save>Simpan</button>
                                            </div>
                                            <div class="certificate-course-assessment-row-actions">
                                                <button
                                                    type="button"
                                                    class="certificate-course-assessment-menu-toggle"
                                                    aria-label="Opsi poin penilaian"
                                                    aria-expanded="false"
                                                    data-assessment-menu-toggle
                                                >
                                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                                        <circle cx="12" cy="5" r="1.7"></circle>
                                                        <circle cx="12" cy="12" r="1.7"></circle>
                                                        <circle cx="12" cy="19" r="1.7"></circle>
                                                    </svg>
                                                </button>
                                                <div class="certificate-course-assessment-menu" data-assessment-menu>
                                                    <button type="button" data-assessment-edit>Edit</button>
                                                    <button type="button" data-assessment-delete>Hapus</button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <select name="assessment_items[__INDEX__][grade]" required data-assessment-grade>
                                            <option value="">Pilih nilai</option>
                                            @foreach (config('course-assessments.grades', []) as $grade => $description)
                                                <option value="{{ $grade }}">{{ $grade }} — {{ $description }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            </template>
                        </fieldset>
                    @endforeach
                    <p class="certificate-course-assessment-unmapped" data-assessment-unmapped hidden>
                        Format penilaian untuk level kursus ini belum tersedia. Sertifikat tidak dapat diterbitkan sebelum level dipetakan.
                    </p>
                    @error('assessment_items') <small class="field-error">{{ $message }}</small> @enderror
                </div>
            @endif
        </fieldset>
    @endforeach
    @error('data_pendukung') <small class="field-error">{{ $message }}</small> @enderror
    <label class="certificate-issuance-field certificate-issuance-description-field">
        <span data-issuance-description-label>Deskripsi sertifikat <b>*</b></span>
        <textarea name="deskripsi" maxlength="500" required placeholder="Contoh: Telah menyelesaikan program dengan baik" data-issuance-description>{{ old('deskripsi', $reissueCertificate?->deskripsi) }}</textarea>
        @error('deskripsi') <small class="field-error">{{ $message }}</small> @enderror
    </label>
</section>
