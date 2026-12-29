<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateCertificatePdf;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\Sertifikat;
use App\Models\SkillinProgram;
use App\Models\TemplateSertifikat;
use App\Services\CertificateZipService;
use App\Services\CourseAssessmentCatalog;
use App\Services\SubotTrainerDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SertifikatController extends Controller
{
    public function create(
        Request $request,
        CourseAssessmentCatalog $assessmentCatalog,
        SubotTrainerDirectory $trainerDirectory,
    ): View {
        $peserta = Peserta::query()
            ->withCount('sertifikat')
            ->with([
                'sertifikat:id_sertifikat,id_peserta,id_jenis,status',
                'jenisSertifikat:id_jenis,kode',
                'skillinPrograms:id,name',
            ])
            ->orderByRaw('CASE WHEN terdaftar_kursus = 1 OR (id_eksternal IS NULL AND nis IS NOT NULL) THEN 0 ELSE 1 END')
            ->orderByRaw('COALESCE(sumber_diubah_pada, dibuat_pada) DESC')
            ->orderByDesc('id_peserta')
            ->get([
                'id_peserta',
                'id_eksternal',
                'lms_skillin_user_id',
                'nis',
                'nama',
                'terdaftar_kursus',
                'tempat_lahir',
                'tanggal_lahir',
                'email',
                'asal_instansi',
            ]);

        $jenisSertifikat = JenisSertifikat::query()
            ->where('aktif', true)
            ->whereHas('template', fn ($query) => $query->where('aktif', true))
            ->with(['template' => fn ($query) => $query
                ->where('aktif', true)
                ->orderByDesc('id_template')])
            ->orderBy('nama_jenis')
            ->get(['id_jenis', 'kode', 'nama_jenis']);
        $skillinPrograms = SkillinProgram::query()
                ->whereHas('peserta')
                ->orderBy('name')
                ->get(['id', 'name']);
        $issuanceFieldsByType = $jenisSertifikat->mapWithKeys(
            fn (JenisSertifikat $jenis) => [$jenis->kode => $this->issuanceFieldsFor($jenis)],
        )->all();
        $hasCourseCertificate = collect($issuanceFieldsByType)
            ->contains(fn (array $schema) => (bool) ($schema['course_certificate'] ?? false));
        $courseTrainers = collect();
        $courseTrainerLookupError = null;
        if ($hasCourseCertificate) {
            try {
                $courseTrainers = $trainerDirectory->availableTrainers();
            } catch (QueryException|RuntimeException $exception) {
                logger()->error('Gagal memuat trainer dari Manajemen Subot untuk penerbitan sertifikat.', [
                    'exception' => $exception->getMessage(),
                ]);
                $courseTrainerLookupError = 'Data trainer atau folder tanda tangan Manajemen Subot tidak dapat diakses. Penerbitan sertifikat kursus sementara tidak tersedia.';
            }
        }
        $courseAssessmentTemplates = $assessmentCatalog->templatesByLevel();

        $validated = $request->validate([
            'ulangi' => [
                'nullable',
                'integer',
                Rule::exists('sertifikat', 'id_sertifikat')
                    ->where('status', Sertifikat::STATUS_DIBATALKAN),
            ],
        ]);
        $reissueCertificate = isset($validated['ulangi'])
            ? Sertifikat::query()->findOrFail($validated['ulangi'])
            : null;

        $issuedCertificate = session()->has('issuedCertificateId')
            ? Sertifikat::query()
                ->with(['peserta', 'jenis', 'template'])
                ->find(session('issuedCertificateId'))
            : null;
        $issuedCertificates = $request->boolean('batch') && session()->has('issuedCertificateIds')
            ? Sertifikat::query()
                ->with(['peserta', 'jenis'])
                ->whereIn('id_sertifikat', session('issuedCertificateIds'))
                ->orderBy('id_sertifikat')
                ->get()
            : collect();
        $issuedCertificate ??= $issuedCertificates->first();
        $issuedBatchReady = $issuedCertificates->count() > 1
            && $issuedCertificates->every(fn (Sertifikat $certificate) => (
                $certificate->pdf_status === Sertifikat::PDF_STATUS_COMPLETED
                && $certificate->berkas_pdf
                && Storage::disk(config('certificate-issuance.pdf_disk', 'local'))
                    ->exists($certificate->berkas_pdf)
            ));
        $pendingPdfStatuses = [
            Sertifikat::PDF_STATUS_PENDING,
            Sertifikat::PDF_STATUS_PROCESSING,
        ];
        $issuedPdfPending = (
            $issuedCertificate
            && in_array($issuedCertificate->pdf_status, $pendingPdfStatuses, true)
        ) || $issuedCertificates->contains(
            fn (Sertifikat $certificate) => in_array($certificate->pdf_status, $pendingPdfStatuses, true),
        );

        return view('certificates.issue', compact(
            'peserta',
            'jenisSertifikat',
            'skillinPrograms',
            'issuanceFieldsByType',
            'courseTrainers',
            'courseTrainerLookupError',
            'hasCourseCertificate',
            'courseAssessmentTemplates',
            'issuedCertificate',
            'issuedCertificates',
            'issuedBatchReady',
            'issuedPdfPending',
            'reissueCertificate',
        ));
    }

    public function downloadBatch(Request $request, CertificateZipService $zipService): BinaryFileResponse|RedirectResponse
    {
        $validated = $request->validate([
            'certificate_ids' => ['required', 'array', 'min:2'],
            'certificate_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('sertifikat', 'id_sertifikat'),
            ],
        ]);

        $certificates = Sertifikat::query()
            ->whereIn('id_sertifikat', $validated['certificate_ids'])
            ->orderBy('id_sertifikat')
            ->get();

        try {
            return $zipService->download($certificates, 'sertifikat-batch.zip');
        } catch (ValidationException $exception) {
            return redirect()->route('certificate-issues.create', ['batch' => 1])
                ->withErrors($exception->errors());
        }
    }

    public function processPendingPdf(): JsonResponse
    {
        $certificateIds = session('issuedCertificateIds', []);
        if (! is_array($certificateIds) || $certificateIds === []) {
            return response()->json(['pending' => false]);
        }

        $pendingStatuses = [
            Sertifikat::PDF_STATUS_PENDING,
            Sertifikat::PDF_STATUS_PROCESSING,
        ];
        $pendingCount = fn (): int => Sertifikat::query()
            ->whereIn('id_sertifikat', $certificateIds)
            ->whereIn('pdf_status', $pendingStatuses)
            ->count();

        if ($pendingCount() === 0) {
            return response()->json(['pending' => false]);
        }

        $queueConfig = config('queue.connections.certificate_pdfs');
        $queueConnection = $queueConfig['connection'] ?? null;
        $queueTable = $queueConfig['table'] ?? 'jobs';
        $queueName = $queueConfig['queue'] ?? 'certificate-pdfs';
        $hasQueuedJobs = DB::connection($queueConnection)
            ->table($queueTable)
            ->where('queue', $queueName)
            ->exists();

        if (! $hasQueuedJobs) {
            $certificate = Sertifikat::query()
                ->whereIn('id_sertifikat', $certificateIds)
                ->whereIn('pdf_status', $pendingStatuses)
                ->orderBy('id_sertifikat')
                ->first();

            if ($certificate) {
                GenerateCertificatePdf::dispatch($certificate->getKey())
                    ->onConnection('certificate_pdfs')
                    ->onQueue('certificate-pdfs')
                    ->beforeCommit();
            }
        }

        $pendingBefore = $pendingCount();
        Artisan::call('queue:work', [
            'connection' => 'certificate_pdfs',
            '--queue' => 'certificate-pdfs',
            '--once' => true,
            '--tries' => 3,
            '--timeout' => 240,
        ]);
        $pendingAfter = $pendingCount();

        return response()->json([
            'pending' => $pendingAfter > 0,
            'processed' => $pendingAfter < $pendingBefore,
        ]);
    }

    public function store(
        Request $request,
        CourseAssessmentCatalog $assessmentCatalog,
        SubotTrainerDirectory $trainerDirectory,
    ): RedirectResponse {
        if (! is_array($request->input('id_peserta'))) {
            $request->merge(['id_peserta' => [$request->input('id_peserta')]]);
        }

        $typeId = $request->input('id_jenis');
        $typeId = is_scalar($typeId) && is_numeric($typeId) ? (int) $typeId : null;
        $type = $typeId !== null
            ? JenisSertifikat::query()->whereKey($typeId)->first(['nama_jenis', 'kode'])
            : null;
        $typeFields = $type ? $this->issuanceFieldsFor($type)['fields'] : [];
        $isCourseCertificate = $type
            && (bool) ($this->issuanceFieldsFor($type)['course_certificate'] ?? false);
        $assessmentTemplate = $isCourseCertificate
            ? $assessmentCatalog->templateForLevel((string) $request->input('data_pendukung.level', ''))
            : null;
        $validator = Validator::make($request->all(), [
            'id_peserta' => ['required', 'array', 'min:1'],
            'id_peserta.*' => ['required', 'integer', 'distinct', Rule::exists('peserta', 'id_peserta')],
            'id_jenis' => [
                'required',
                'integer',
                Rule::exists('jenis_sertifikat', 'id_jenis')
                    ->where('aktif', true),
            ],
            'id_template' => [
                'nullable',
                'integer',
                Rule::exists('template_sertifikat', 'id_template')
                    ->where('id_jenis', $typeId)
                    ->where('aktif', true),
            ],
            'nomor_sertifikat' => ['required', 'string', 'max:50'],
            'tanggal_terbit' => ['required', 'date'],
            'periode_mulai' => ['required', 'date'],
            'periode_selesai' => ['required', 'date', 'after_or_equal:periode_mulai'],
            'data_pendukung' => $typeFields
                ? ['required', 'array:'.implode(',', array_column($typeFields, 'key'))]
                : ['nullable', 'array'],
            'deskripsi' => [$isCourseCertificate ? 'nullable' : 'required', 'string', 'max:500'],
            'trainer_id' => [$isCourseCertificate ? 'required' : 'nullable', 'integer'],
        ]);
        foreach ($typeFields as $field) {
            $rules = [$field['required'] ? 'required' : 'nullable'];
            if (($field['type'] ?? null) === 'date') {
                $rules[] = 'date';
            } else {
                $rules[] = 'string';
                $rules[] = 'max:150';
            }
            if (! empty($field['options'])) {
                $rules[] = Rule::in($field['options']);
            }
            $validator->addRules([
                'data_pendukung.'.$field['key'] => $rules,
            ]);
        }
        if ($isCourseCertificate && $assessmentTemplate) {
            $validator->addRules([
                'assessment_items' => ['required', 'array', 'min:1', 'max:50'],
                'assessment_items.*' => ['required', 'array:label,grade'],
                'assessment_items.*.label' => ['required', 'string', 'max:100'],
                'assessment_items.*.grade' => [
                    'required',
                    'string',
                    Rule::in(array_keys(config('course-assessments.grades', []))),
                ],
            ]);
        }
        $validator->after(function ($validator) use ($request, $isCourseCertificate, $assessmentTemplate) {
            if ($isCourseCertificate && ! $assessmentTemplate) {
                $validator->errors()->add(
                    'data_pendukung.level',
                    'Format penilaian untuk level kursus ini belum tersedia.',
                );
            }

            $participants = $request->input('id_peserta', []);
            if (! is_array($participants)) {
                return;
            }

            if ($isCourseCertificate && $participants !== []) {
                $eligibleParticipantIds = Peserta::query()
                    ->whereIn('id_peserta', $participants)
                    ->where(function ($query) {
                        $query->where('terdaftar_kursus', true)
                            ->orWhere(function ($query) {
                                $query->whereNull('id_eksternal')
                                    ->whereNotNull('nis');
                            })
                            ->orWhereHas('jenisSertifikat', fn ($query) => $query
                                ->whereIn('jenis_sertifikat.kode', ['KURSUS', '34']));
                    })
                    ->pluck('id_peserta')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                if (count($eligibleParticipantIds) !== count(array_unique(array_map('strval', $participants)))) {
                    $validator->errors()->add(
                        'id_peserta',
                        'Pilih hanya peserta yang terdaftar pada kursus.',
                    );
                }
            }

            if (count($participants) <= 1) {
                return;
            }

            $number = trim((string) $request->input('nomor_sertifikat', ''));
            if ($number === '') {
                return;
            }
            $issueYear = substr(trim((string) $request->input('tanggal_terbit', '')), 0, 4);
            $sequence = $this->certificateNumberSequenceDetails($number, $issueYear);
            if (! $sequence) {
                $validator->errors()->add(
                    'nomor_sertifikat',
                    'Nomor awal batch harus memiliki angka urut selain tahun.',
                );

                return;
            }

            $numericSuffix = ltrim($sequence['suffix'], '0') ?: '0';
            $startNumber = filter_var($numericSuffix, FILTER_VALIDATE_INT);
            $lastIncrement = count($participants) - 1;
            if ($startNumber === false || $startNumber > PHP_INT_MAX - $lastIncrement) {
                $validator->errors()->add(
                    'nomor_sertifikat',
                    'Rentang nomor batch terlalu besar untuk dibuat berurutan.',
                );

                return;
            }

            $lastSuffix = str_pad(
                (string) ($startNumber + $lastIncrement),
                strlen($sequence['suffix']),
                '0',
                STR_PAD_LEFT,
            );
            $lastNumber = substr_replace(
                $sequence['normalized_number'],
                $lastSuffix,
                $sequence['suffix_offset'],
                strlen($sequence['suffix']),
            );
            if (strlen($lastNumber) > 50) {
                $validator->errors()->add(
                    'nomor_sertifikat',
                    'Nomor sertifikat batch melebihi 50 karakter.',
                );
            }
        });
        if ($validator->fails()) {
            return redirect()->route('certificate-issues.create')
                ->withErrors($validator)
                ->withInput();
        }

        $validated = $validator->validated();
        $supportValues = [];
        $legacyValues = ['durasi' => null, 'nilai' => null, 'predikat' => null];
        foreach ($typeFields as $field) {
            $value = $validated['data_pendukung'][$field['key']] ?? null;
            if ($value !== null && $value !== '') {
                $supportValues[$field['key']] = $value;
            }
            if (isset($field['column'])) {
                $legacyValues[$field['column']] = $value;
            }
        }
        if ($isCourseCertificate) {
            $support = $validated['data_pendukung'];
            $trainer = $trainerDirectory->findForIssuance((int) $validated['trainer_id']);
            if (! $trainer) {
                return redirect()->route('certificate-issues.create')
                    ->withErrors([
                        'trainer_id' => 'Pilih trainer aktif yang memiliki tanda tangan di Manajemen Subot.',
                    ])
                    ->withInput();
            }

            try {
                $signatureSnapshotPath = $trainerDirectory->snapshotSignature($trainer);
            } catch (RuntimeException $exception) {
                logger()->warning('Gagal mengambil tanda tangan trainer dari Manajemen Subot saat penerbitan sertifikat.', [
                    'trainer_id' => (int) $trainer->id,
                    'exception' => $exception->getMessage(),
                ]);

                return redirect()->route('certificate-issues.create')
                    ->withErrors([
                        'trainer_id' => 'Tanda tangan trainer tidak dapat diakses dari Manajemen Subot. Pastikan file JPG atau PNG tersedia, lalu muat ulang halaman dan pilih trainer kembali.',
                    ])
                    ->withInput();
            }
            $assessmentCriteria = [];
            $criterionIndex = 1;
            foreach ($validated['assessment_items'] as $criterion) {
                $assessmentCriteria[] = [
                    'key' => 'assessment_'.$criterionIndex++,
                    'label' => trim($criterion['label']),
                    'grade' => $criterion['grade'],
                ];
            }
            $supportValues['assessment'] = [
                'level' => $support['level'],
                'template' => $assessmentTemplate['title'],
                'criteria' => $assessmentCriteria,
            ];
            $supportValues['trainer'] = [
                'id' => (int) $trainer->id,
                'name' => (string) $trainer->nama,
                'signature_path' => $signatureSnapshotPath,
            ];
            $validated['deskripsi'] = sprintf(
                'Telah menyelesaikan pembelajaran %s tahun %s dengan prestasi %s pada level %s.',
                $support['nama_kursus'],
                $support['tahun_ajaran'],
                $support['prestasi'],
                $support['level'],
            );
        }
        $certificateNumbers = $this->certificateNumberSeries(
            trim($validated['nomor_sertifikat']),
            count($validated['id_peserta']),
            substr($validated['tanggal_terbit'], 0, 4),
        );
        $createCertificates = function () use (
            $validated,
            $supportValues,
            $legacyValues,
            $certificateNumbers,
            $isCourseCertificate,
        ) {
            $jenis = JenisSertifikat::query()
                ->whereKey($validated['id_jenis'])
                ->where('aktif', true)
                ->lockForUpdate()
                ->first();
            $template = TemplateSertifikat::query()
                ->where('id_jenis', $validated['id_jenis'])
                ->where('aktif', true)
                ->orderByDesc('id_template')
                ->lockForUpdate()
                ->first();

            if (! $jenis) {
                throw ValidationException::withMessages([
                    'id_jenis' => 'Jenis sertifikat sudah tidak aktif. Pilih jenis lain.',
                ]);
            }

            if (! $template) {
                throw ValidationException::withMessages([
                    'id_jenis' => 'Jenis sertifikat sudah tidak memiliki template aktif. Pilih jenis lain.',
                ]);
            }

            if (
                ! empty($validated['id_template'])
                && (int) $validated['id_template'] !== $template->getKey()
            ) {
                throw ValidationException::withMessages([
                    'id_jenis' => 'Template aktif telah berubah. Periksa kembali pratinjau sertifikat.',
                ]);
            }

            $existingCertificates = Sertifikat::query()
                ->whereIn('id_peserta', $validated['id_peserta'])
                ->where('id_jenis', $validated['id_jenis'])
                ->where('status', Sertifikat::STATUS_AKTIF);
            if ($isCourseCertificate) {
                $alreadyIssued = $existingCertificates
                    ->get(['id_peserta', 'data_pendukung'])
                    ->contains(function (Sertifikat $certificate) use ($supportValues): bool {
                        $existingSupport = $certificate->data_pendukung ?? [];
                        $existingCourse = $this->normalizeCourseIdentity($existingSupport['nama_kursus'] ?? '');
                        $existingLevel = $this->normalizeCourseIdentity($existingSupport['level'] ?? '');

                        return $existingCourse !== ''
                            && $existingLevel !== ''
                            && $existingCourse === $this->normalizeCourseIdentity($supportValues['nama_kursus'] ?? '')
                            && $existingLevel === $this->normalizeCourseIdentity($supportValues['level'] ?? '');
                    });
            } else {
                $alreadyIssued = $existingCertificates->exists();
            }
            if ($alreadyIssued) {
                throw ValidationException::withMessages([
                    'id_peserta' => $isCourseCertificate
                        ? 'Sebagian peserta sudah memiliki sertifikat Kursus aktif untuk nama kursus dan level ini.'
                        : 'Sebagian peserta sudah memiliki sertifikat aktif untuk jenis ini. Periksa kembali pilihan peserta.',
                ]);
            }

            if (Sertifikat::query()->whereIn('nomor_sertifikat', $certificateNumbers)->exists()) {
                throw ValidationException::withMessages([
                    'nomor_sertifikat' => 'Salah satu nomor sertifikat sudah pernah digunakan. Gunakan nomor lain.',
                ]);
            }

            $issued = [];
            foreach ($validated['id_peserta'] as $index => $participantId) {
                $certificate = Sertifikat::query()->create([
                    'nomor_sertifikat' => $certificateNumbers[$index],
                    'token_publik' => bin2hex(random_bytes(32)),
                    'kode_verifikasi' => strtoupper(bin2hex(random_bytes(6))),
                    'id_peserta' => $participantId,
                    'id_jenis' => $validated['id_jenis'],
                    'id_admin' => auth()->user()->getAuthIdentifier(),
                    'id_template' => $template->getKey(),
                    'periode_mulai' => $validated['periode_mulai'],
                    'periode_selesai' => $validated['periode_selesai'],
                    'durasi' => $legacyValues['durasi'],
                    'nilai' => $legacyValues['nilai'],
                    'predikat' => $legacyValues['predikat'],
                    'deskripsi' => $validated['deskripsi'],
                    'data_pendukung' => $supportValues,
                    'tanggal_terbit' => $validated['tanggal_terbit'],
                    'status' => Sertifikat::STATUS_AKTIF,
                    'pdf_status' => Sertifikat::PDF_STATUS_PENDING,
                ]);
                GenerateCertificatePdf::dispatch($certificate->getKey())
                    ->onConnection('certificate_pdfs')
                    ->onQueue('certificate-pdfs')
                    ->beforeCommit();
                $issued[] = $certificate->getKey();
            }

            return $issued;
        };
        try {
            $certificateIds = DB::transaction($createCertificates, attempts: 3);
        } catch (\Throwable $exception) {
            if (
                ! empty($signatureSnapshotPath)
                && Storage::disk('local')->exists($signatureSnapshotPath)
                && ! Storage::disk('local')->delete($signatureSnapshotPath)
            ) {
                logger()->warning('Gagal membersihkan snapshot tanda tangan setelah penerbitan sertifikat gagal.', [
                    'path' => $signatureSnapshotPath,
                ]);
            }

            throw $exception;
        }

        session()->put('issuedCertificateIds', $certificateIds);

        return redirect()->route('certificate-issues.create', ['batch' => 1])
            ->with('success', count($certificateIds) === 1
                ? 'Sertifikat berhasil diterbitkan.'
                : count($certificateIds).' sertifikat berhasil diterbitkan.');
    }

    private function certificateNumberSeries(string $startingNumber, int $count, ?string $issueYear = null): array
    {
        if ($count === 1) {
            $issueYear = $issueYear ?: now()->format('Y');
            $normalized = $this->normalizeCertificateNumberYear($startingNumber, $issueYear);

            return [$normalized];
        }

        $issueYear = $issueYear ?: now()->format('Y');
        $sequence = $this->certificateNumberSequenceDetails($startingNumber, $issueYear);
        if (! $sequence) {
            throw ValidationException::withMessages([
                'nomor_sertifikat' => 'Nomor awal batch harus memiliki angka urut selain tahun.',
            ]);
        }
        $suffix = $sequence['suffix'];
        $start = (int) (ltrim($suffix, '0') ?: '0');

        return array_map(
            fn (int $offset): string => substr_replace(
                $sequence['normalized_number'],
                str_pad(
                    (string) ($start + $offset),
                    strlen($suffix),
                    '0',
                    STR_PAD_LEFT,
                ),
                $sequence['suffix_offset'],
                strlen($suffix),
            ),
            range(0, $count - 1),
        );
    }

    private function normalizeCertificateNumberYear(string $number, string $issueYear): string
    {
        if (! preg_match('/^\d{4}$/', $issueYear)) {
            return $number;
        }

        return preg_replace(
            '/(?<!\d)(?:19|20)\d{2}(?!\d)/',
            $issueYear,
            $number,
        ) ?? $number;
    }

    private function certificateNumberSequenceDetails(string $number, string $issueYear): ?array
    {
        $normalized = $this->normalizeCertificateNumberYear($number, $issueYear);
        if (! preg_match_all('/\d+/', $normalized, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        foreach ($matches[0] as [$suffix, $offset]) {
            if (preg_match('/^(?:19|20)\d{2}$/', $suffix) && strlen($suffix) === 4) {
                continue;
            }

            return [
                'suffix' => $suffix,
                'suffix_offset' => $offset,
                'normalized_number' => $normalized,
            ];
        }

        return null;
    }

    public function download(Sertifikat $sertifikat)
    {
        abort_unless($sertifikat->berkas_pdf, 404);
        $disk = Storage::disk(config('certificate-issuance.pdf_disk', 'local'));
        abort_unless($disk->exists($sertifikat->berkas_pdf), 404);

        $filename = $this->certificateFilename($sertifikat);

        return $disk->download($sertifikat->berkas_pdf, $filename);
    }

    public function preview(Sertifikat $sertifikat)
    {
        abort_unless($sertifikat->berkas_pdf, 404);
        $disk = Storage::disk(config('certificate-issuance.pdf_disk', 'local'));
        abort_unless($disk->exists($sertifikat->berkas_pdf), 404);

        $filename = $this->certificateFilename($sertifikat);

        return $disk->response(
            $sertifikat->berkas_pdf,
            $filename,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ],
            'inline',
        );
    }

    private function certificateFilename(Sertifikat $sertifikat): string
    {
        $studentName = preg_replace('/[^A-Za-z0-9._-]+/', '-', $sertifikat->peserta?->nama ?? '');
        $studentName = trim($studentName ?: '', '.-');
        $certificateNumber = preg_replace('/[^A-Za-z0-9._-]+/', '-', $sertifikat->nomor_sertifikat);
        $certificateNumber = trim($certificateNumber ?: '', '.-');
        $filename = implode('-', array_filter(
            [$studentName, $certificateNumber],
            fn (string $part) => $part !== '',
        ));

        return ($filename !== '' ? $filename : 'sertifikat').'.pdf';
    }

    private function issuanceFieldsFor(JenisSertifikat $jenis): array
    {
        $types = config('certificate-issuance.types', []);
        $schema = $types[strtoupper($jenis->kode)] ?? null;
        if ($schema) {
            return $this->hydrateIssuanceFieldOptions($schema);
        }

        $name = mb_strtolower(trim($jenis->nama_jenis));
        foreach ($types as $candidate) {
            if (in_array($name, $candidate['names'] ?? [], true)) {
                return $this->hydrateIssuanceFieldOptions($candidate);
            }
        }

        return ['title' => 'Data pendukung', 'fields' => []];
    }

    private function hydrateIssuanceFieldOptions(array $schema): array
    {
        foreach ($schema['fields'] as &$field) {
            if (($field['options_source'] ?? null) === 'subot_data_levels') {
                $field['options'] = $this->subotCourseLevels();
            }
        }
        unset($field);

        return $schema;
    }

    private function subotCourseLevels(): array
    {
        try {
            return DB::connection('subot')
                ->table('data_levels')
                ->whereNotNull('levels')
                ->where('levels', '!=', '')
                ->distinct()
                ->pluck('levels')
                ->map(fn ($level) => trim((string) $level))
                ->filter(fn (string $level) => $level !== '')
                ->unique(fn (string $level) => mb_strtolower($level))
                ->sort(fn (string $left, string $right) => strcasecmp($left, $right))
                ->values()
                ->all();
        } catch (QueryException) {
            return [];
        }
    }

    private function normalizeCourseIdentity(mixed $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim((string) $value));

        return mb_strtolower(trim($normalized ?? ''));
    }
}
