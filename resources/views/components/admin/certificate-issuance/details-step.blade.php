@props([
    'reissueCertificate' => null,
    'issuanceFieldsByType' => [],
    'courseTrainers' => [],
    'courseAssessmentTemplates' => [],
])

@php
    $previousAssessmentGrades = collect($reissueCertificate?->data_pendukung['assessment']['criteria'] ?? [])
        ->pluck('grade', 'key');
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
                        @php($normalizedLevel = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $level))))
                        <fieldset
                            class="certificate-course-assessment"
                            data-assessment-level="{{ $normalizedLevel }}"
                            disabled
                            hidden
                        >
                            <legend>{{ $assessment['title'] }} — Daftar Nilai</legend>
                            <div class="certificate-course-assessment-table-wrap">
                                <table class="certificate-course-assessment-table">
                                    <thead>
                                        <tr>
                                            <th>Point Penilaian</th>
                                            <th>Nilai</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($assessment['criteria'] as $criterionKey => $criterionLabel)
                                            <tr>
                                                <td>{{ $criterionLabel }}</td>
                                                <td>
                                                    <select
                                                        name="penilaian[{{ $criterionKey }}]"
                                                        required
                                                        data-assessment-grade
                                                    >
                                                        <option value="">Pilih nilai</option>
                                                        @foreach (config('course-assessments.grades', []) as $grade => $description)
                                                            <option
                                                                value="{{ $grade }}"
                                                                @selected((string) old('penilaian.'.$criterionKey, $previousAssessmentGrades->get($criterionKey, '')) === (string) $grade)
                                                            >{{ $grade }} — {{ $description }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error('penilaian.'.$criterionKey)
                                                        <small class="field-error">{{ $message }}</small>
                                                    @enderror
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </fieldset>
                    @endforeach
                    <p class="certificate-course-assessment-unmapped" data-assessment-unmapped hidden>
                        Format penilaian untuk level kursus ini belum tersedia. Sertifikat tidak dapat diterbitkan sebelum level dipetakan.
                    </p>
                    @error('penilaian') <small class="field-error">{{ $message }}</small> @enderror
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
