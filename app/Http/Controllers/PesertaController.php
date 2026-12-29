<?php

namespace App\Http\Controllers;

use App\Imports\PesertaImport;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\SkillinProgram;
use App\Services\CourseParticipantSyncService;
use App\Services\SubotStudentApiClient;
use App\Services\SubotStudentIntegrationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Validation\ValidationException;

class PesertaController extends Controller
{
    public function index(
        Request $request,
        CourseParticipantSyncService $courseParticipantSync,
        SubotStudentApiClient $subotStudentApiClient,
        SubotStudentIntegrationService $subotStudentIntegration,
    ): View|JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'jenis' => ['nullable', 'integer', Rule::exists('jenis_sertifikat', 'id_jenis')],
            'program' => ['nullable', 'integer', Rule::exists('skillin_programs', 'id')],
            'per_page' => ['nullable', Rule::in(['10', '25', '50'])],
            'sort' => ['nullable', Rule::in(['newest', 'oldest'])],
            'edit' => ['nullable', 'integer', Rule::exists('peserta', 'id_peserta')],
        ]);
        $search = trim($validated['search'] ?? '');
        $selectedType = (string) ($validated['jenis'] ?? '');
        $perPage = (int) ($validated['per_page'] ?? 10);
        $sort = $validated['sort'] ?? 'newest';
        $isCourseView = false;

        $selectedTypeCode = $selectedType !== ''
            ? JenisSertifikat::query()->whereKey((int) $selectedType)->value('kode')
            : null;
        $selectedSkillinProgram = (string) ($validated['program'] ?? '');
        $skillinPrograms = $selectedTypeCode === 'SKILLIN'
            ? SkillinProgram::query()->where('has_template', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        if (in_array($selectedTypeCode, ['KURSUS', '34'], true)) {
            $isCourseView = true;
            $courseParticipantSync->sync();
            $participants = Peserta::query()
                ->where(function ($query) {
                    $query->where('terdaftar_kursus', true)
                        ->orWhere(function ($query) {
                            $query->whereNull('id_eksternal')
                                ->whereNotNull('nis');
                        })
                        ->orWhereHas('jenisSertifikat', fn ($query) => $query
                            ->whereIn('jenis_sertifikat.kode', ['KURSUS', '34']));
                })
                ->withCount('sertifikat')
                ->with(['sertifikat:id_sertifikat,id_peserta,id_jenis,status'])
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('nama', 'like', "%{$search}%")
                            ->orWhere('nis', 'like', "%{$search}%");
                    });
                })
                ->orderByRaw(
                    'COALESCE(sumber_diubah_pada, dibuat_pada) '.($sort === 'oldest' ? 'asc' : 'desc'),
                )
                ->orderBy('id_peserta', $sort === 'oldest' ? 'asc' : 'desc')
                ->paginate($perPage)
                ->withQueryString();

            $studentIds = $participants->getCollection()
                ->pluck('id_eksternal')
                ->filter()
                ->unique()
                ->values()
                ->all();
            if ($studentIds !== []) {
                try {
                    $subotStudentApiClient->syncByIds($studentIds, $subotStudentIntegration);
                } catch (ConnectionException|RuntimeException|ValidationException $exception) {
                    logger()->error('Gagal menyinkronkan peserta Kursus dari Manajemen Subot.', [
                        'exception' => $exception->getMessage(),
                    ]);
                    session()->flash(
                        'error',
                        'Data Subot belum berhasil diperbarui. Daftar menampilkan data yang sudah tersimpan; silakan coba lagi.',
                    );
                }

                $latestParticipants = Peserta::query()
                    ->whereIn('id_eksternal', $studentIds)
                    ->withCount('sertifikat')
                    ->with(['sertifikat:id_sertifikat,id_peserta,id_jenis,status'])
                    ->get()
                    ->keyBy('id_eksternal');
                $participants->setCollection($participants->getCollection()->map(
                    fn (Peserta $participant) => $latestParticipants->get($participant->id_eksternal)
                        ?? $participant,
                ));
            }

            $participants->getCollection()->transform(function ($course) {
                $course->source = ($course->lms_skillin_user_id ?? null)
                    ? 'skillin'
                    : ($course->id_eksternal ? 'kursus' : 'peserta-kursus');
                return $course;
            });
            $editParticipant = isset($validated['edit'])
                ? Peserta::query()->findOrFail($validated['edit'])
                : null;
            if ($editParticipant) {
                $editParticipant->setAttribute('source', 'peserta-kursus');
            }
        } elseif ($selectedType === '') {
            $courseParticipants = Schema::hasTable('kursus')
                ? DB::table('kursus')->select(['id', 'nis', 'nama'])->get()
                : collect();

            $regularParticipants = Peserta::query()
                ->withCount('sertifikat')
                ->where(function ($query) {
                    $query->whereNull('id_eksternal')
                        ->orWhere('terdaftar_kursus', true)
                        ->orWhereHas('jenisSertifikat', fn ($query) => $query
                            ->whereIn('jenis_sertifikat.kode', ['KURSUS', '34']));
                })
                ->get();

            $combined = collect();

            foreach ($regularParticipants as $participant) {
                $participant->setAttribute(
                    'source',
                    $participant->lms_skillin_user_id
                        ? 'skillin'
                        : ($participant->id_eksternal ? 'kursus' : 'peserta'),
                );
                $combined->put('peserta:'.strtolower(trim((string) $participant->nama)), $participant);
            }

            foreach ($courseParticipants as $course) {
                $key = 'peserta:'.strtolower(trim((string) $course->nama));

                if ($combined->has($key)) {
                    $participant = $combined->get($key);
                    $participant->setAttribute('nis', $course->nis);
                    $participant->setAttribute(
                        'source',
                        $participant->lms_skillin_user_id
                            ? 'skillin'
                            : ($participant->id_eksternal ? 'kursus' : 'peserta-kursus'),
                    );
                    $combined->put($key, $participant);
                } else {
                    $course->id_peserta = null;
                    $course->email = null;
                    $course->asal_instansi = null;
                    $course->sertifikat_count = 0;
                    $course->dibuat_pada = null;
                    $course->source = 'kursus';
                    $combined->put('kursus:'.$course->id, $course);
                }
            }

            $combined = $combined->values();

            if ($search !== '') {
                $needle = strtolower($search);
                $combined = $combined->filter(function ($participant) use ($needle) {
                    return str_contains(strtolower((string) $participant->nama), $needle)
                        || str_contains(strtolower((string) $participant->email), $needle)
                        || str_contains(strtolower((string) $participant->asal_instansi), $needle)
                        || str_contains(strtolower((string) $participant->nis), $needle);
                })->values();
            }

            $combined = $sort === 'oldest'
                ? $combined->sortBy(fn ($participant) =>
                    $participant->dibuat_pada?->getTimestamp()
                    ?? (is_numeric($participant->nis) ? (int) $participant->nis : PHP_INT_MAX)
                )->values()
                : $combined->sortByDesc(fn ($participant) =>
                    $participant->dibuat_pada?->getTimestamp()
                    ?? (is_numeric($participant->nis) ? (int) $participant->nis : 0)
                )->values();

            $page = max(1, (int) $request->integer('page', 1));
            $participants = new LengthAwarePaginator(
                $combined->slice(($page - 1) * $perPage, $perPage)->values(),
                $combined->count(),
                $perPage,
                $page,
                ['path' => $request->url(), 'query' => $request->query()],
            );
            $editParticipant = isset($validated['edit'])
                ? Peserta::query()->findOrFail($validated['edit'])
                : null;
        } else {
            $participants = Peserta::query()
                ->withCount('sertifikat')
                ->when($selectedTypeCode === 'SKILLIN', fn ($query) => $query->with([
                    'skillinPrograms:id,name',
                    'skillinCertificates.program:id,name',
                ]))
                ->when($search !== '', function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query->where('nama', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('asal_instansi', 'like', "%{$search}%");
                    });
                })
                ->when($selectedType !== '', fn ($query) => $query->where(function ($query) use ($selectedType) {
                    $query->whereHas(
                        'sertifikat',
                        fn ($certificateQuery) => $certificateQuery->where('id_jenis', $selectedType),
                    )->orWhereHas(
                        'jenisSertifikat',
                        fn ($typeQuery) => $typeQuery->where('jenis_sertifikat.id_jenis', $selectedType),
                    );
                }))
                ->when($selectedTypeCode === 'SKILLIN', fn ($query) => $query->whereHas(
                    'skillinPrograms',
                    fn ($programQuery) => $programQuery->when(
                        $selectedSkillinProgram !== '',
                        fn ($programQuery) => $programQuery->where('skillin_programs.id', $selectedSkillinProgram),
                    ),
                ))
                ->when($selectedTypeCode === 'SKILLIN', fn ($query) => $query
                    ->withMax('skillinCertificates as latest_skillin_issued_at', 'issued_at')
                    ->withMax('skillinCertificates as latest_skillin_synced_at', 'created_at'))
                ->when($selectedTypeCode === 'SKILLIN', fn ($query) => $query
                    ->orderBy('latest_skillin_issued_at', $sort === 'oldest' ? 'asc' : 'desc')
                    ->orderBy('latest_skillin_synced_at', $sort === 'oldest' ? 'asc' : 'desc'))
                ->orderBy('dibuat_pada', $sort === 'oldest' ? 'asc' : 'desc')
                ->orderBy('id_peserta', $sort === 'oldest' ? 'asc' : 'desc')
                ->paginate($perPage)
                ->withQueryString();

            $courseNisByName = Schema::hasTable('kursus')
                ? DB::table('kursus')
                    ->select(['nama', 'nis'])
                    ->get()
                    ->keyBy(fn ($course) => strtolower(trim((string) $course->nama)))
                : collect();

            $participants->getCollection()->transform(function (Peserta $participant) use ($courseNisByName) {
                $course = $courseNisByName->get(strtolower(trim((string) $participant->nama)));
                $participant->setAttribute('nis', $course?->nis ?? $participant->nis);
                $participant->setAttribute(
                    'source',
                    $participant->lms_skillin_user_id
                        ? 'skillin'
                        : ($participant->id_eksternal ? 'kursus' : 'peserta'),
                );
                return $participant;
            });

            $editParticipant = isset($validated['edit'])
                ? Peserta::query()->findOrFail($validated['edit'])
                : null;
        }

        $certificateTypes = JenisSertifikat::query()
            ->where('aktif', true)
            ->whereIn('kode', ['KURSUS', '34', 'PKL', 'MAGANG', 'UJIKOM', 'LPK', 'SKILLIN'])
            ->get(['id_jenis', 'kode', 'nama_jenis'])
            ->sortBy(fn (JenisSertifikat $certificateType) =>
                ['KURSUS' => 1, '34' => 1, 'PKL' => 2, 'MAGANG' => 3, 'UJIKOM' => 4, 'LPK' => 5, 'SKILLIN' => 6][$certificateType->kode]
            )
            ->values();
        $selectedCertificateTypeName = $selectedType !== ''
            ? ($certificateTypes->firstWhere('id_jenis', (int) $selectedType)?->nama_jenis)
            : null;

        if (
            $editParticipant?->id_eksternal !== null
            || $editParticipant?->lms_skillin_user_id !== null
        ) {
            $editParticipant = null;
        }

        if ($request->boolean('partial')) {
            return response()->json([
                'table' => view('components.admin.participant-table', [
                    'participants' => $participants,
                    'isCourseView' => $isCourseView,
                    'showProgram' => $selectedTypeCode === 'SKILLIN',
                    'selectedSkillinProgram' => $selectedSkillinProgram,
                ])->render(),
                'footer' => view('participants.partials.pagination', [
                    'participants' => $participants,
                ])->render(),
                'summary' => sprintf(
                    'Menampilkan %d dari %d peserta',
                    $participants->count(),
                    $participants->total(),
                ),
            ]);
        }

        $participantSearchSuggestions = Peserta::query()
            ->where(function ($query) {
                $query->whereNull('id_eksternal')
                    ->orWhere('terdaftar_kursus', true);
            })
            ->orderBy('nama')
            ->pluck('nama');
        if (Schema::hasTable('kursus')) {
            $participantSearchSuggestions = $participantSearchSuggestions->merge(
                DB::table('kursus')->orderBy('nama')->pluck('nama'),
            );
        }
        $participantSearchSuggestions = $participantSearchSuggestions
            ->filter(fn ($name) => is_string($name) && trim($name) !== '')
            ->unique(fn ($name) => mb_strtolower(trim($name)))
            ->values();

        return view('participants.index', compact(
            'participants',
            'certificateTypes',
            'skillinPrograms',
            'participantSearchSuggestions',
            'selectedCertificateTypeName',
            'search',
            'selectedType',
            'selectedTypeCode',
            'selectedSkillinProgram',
            'perPage',
            'sort',
            'editParticipant',
            'isCourseView',
        ));
    }

    public function create(): View
    {
        return view('participants.create', ['participant' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $typeId = $request->input('jenis');
        $typeId = is_scalar($typeId) && is_numeric($typeId) ? (int) $typeId : null;
        $type = $typeId !== null
            ? JenisSertifikat::query()->find($typeId, ['id_jenis', 'kode'])
            : null;
        if ($type?->kode === 'SKILLIN') {
            return redirect()
                ->route('participants.index', ['jenis' => $type->id_jenis])
                ->with('error', 'Data peserta Pelatihan Skillin dikelola melalui sinkronisasi LMS.');
        }

        $isCourseContext = $type && in_array($type->kode, ['KURSUS', '34'], true);
        $validated = $request->validate([
            ...$this->participantRules(null, $isCourseContext),
            'jenis' => ['nullable', 'integer', Rule::exists('jenis_sertifikat', 'id_jenis')],
        ]);
        $selectedType = $validated['jenis'] ?? null;
        unset($validated['jenis']);
        DB::transaction(function () use ($validated, $selectedType) {
            $participant = Peserta::query()->create($validated);
            if ($selectedType) {
                $participant->jenisSertifikat()->syncWithoutDetaching([$selectedType]);
            }
        });

        return redirect()->route('participants.index', $selectedType ? ['jenis' => $selectedType] : [])
            ->with('success', 'Data peserta berhasil ditambahkan.');
    }

    public function show(Peserta $peserta): View
    {
        $peserta->load([
            'sertifikat' => fn ($query) => $query
                ->with('jenis:id_jenis,nama_jenis')
                ->orderByDesc('tanggal_terbit'),
        ]);
        $peserta->setAttribute('sertifikat_count', $peserta->sertifikat->count());

        return view('participants.show', compact('peserta'));
    }

    public function edit(Peserta $peserta): View|RedirectResponse
    {
        if ($peserta->id_eksternal !== null || $peserta->lms_skillin_user_id !== null) {
            return redirect()
                ->route('participants.index')
                ->with('error', 'Data peserta yang berasal dari sistem terintegrasi dikelola di sistem sumbernya.');
        }

        return view('participants.edit', ['participant' => $peserta]);
    }

    public function update(Request $request, Peserta $peserta): RedirectResponse
    {
        $typeId = $request->input('jenis');
        $typeId = is_scalar($typeId) && is_numeric($typeId) ? (int) $typeId : null;
        $selectedType = $typeId !== null
            ? JenisSertifikat::query()->find($typeId, ['id_jenis', 'kode'])
            : null;
        if ($peserta->id_eksternal !== null || $peserta->lms_skillin_user_id !== null) {
            return redirect()
                ->route('participants.index', $selectedType ? ['jenis' => $selectedType->id_jenis] : [])
                ->with('error', 'Data peserta yang berasal dari sistem terintegrasi dikelola di sistem sumbernya.');
        }
        if ($selectedType?->kode === 'SKILLIN') {
            return redirect()
                ->route('participants.index', ['jenis' => $selectedType->id_jenis])
                ->with('error', 'Peserta Pelatihan Skillin hanya dapat ditambahkan melalui sinkronisasi LMS.');
        }

        $validator = Validator::make($request->all(), [
            ...$this->participantRules($peserta),
            'jenis' => ['nullable', 'integer', Rule::exists('jenis_sertifikat', 'id_jenis')],
        ]);

        if ($validator->fails()) {
            $redirectParameters = ['edit' => $peserta->getKey()];
            if ($selectedType) {
                $redirectParameters['jenis'] = $selectedType->id_jenis;
            }

            return redirect()
                ->route('participants.index', $redirectParameters)
                ->withErrors($validator)
                ->withInput();
        }

        $attributes = $validator->validated();
        $selectedTypeId = $attributes['jenis'] ?? null;
        unset($attributes['jenis']);
        $previousNis = $peserta->nis;
        DB::transaction(function () use ($peserta, $attributes, $previousNis, $selectedTypeId) {
            if ($previousNis !== null && Schema::hasTable('kursus')) {
                DB::table('kursus')
                    ->where('nis', $previousNis)
                    ->update([
                        'nis' => $attributes['nis'],
                        'nama' => $attributes['nama'],
                    ]);
            }

            $peserta->update($attributes);
            if ($selectedTypeId) {
                $peserta->jenisSertifikat()->syncWithoutDetaching([$selectedTypeId]);
            }
        });

        return redirect()
            ->route('participants.index', $selectedTypeId ? ['jenis' => $selectedTypeId] : [])
            ->with('success', 'Data peserta berhasil diperbarui.');
    }

    public function destroy(Request $request, Peserta $peserta): RedirectResponse
    {
        $validated = $request->validate([
            'jenis' => ['nullable', 'integer', Rule::exists('jenis_sertifikat', 'id_jenis')],
        ]);
        $selectedTypeId = $validated['jenis'] ?? null;

        if ($peserta->id_eksternal !== null || $peserta->lms_skillin_user_id !== null) {
            return redirect()
                ->route('participants.index', $selectedTypeId ? ['jenis' => $selectedTypeId] : [])
                ->with('error', 'Data peserta yang berasal dari sistem terintegrasi dikelola di sistem sumbernya.');
        }

        if ($peserta->sertifikat()->exists()) {
            return redirect()->route('participants.index', $selectedTypeId ? ['jenis' => $selectedTypeId] : [])
                ->with('error', 'Peserta tidak dapat dihapus karena masih memiliki sertifikat.');
        }

        $peserta->delete();

        return redirect()
            ->route('participants.index', $selectedTypeId ? ['jenis' => $selectedTypeId] : [])
            ->with('success', 'Data peserta berhasil dihapus.');
    }

    public function import(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
            'jenis' => ['nullable', 'integer', Rule::exists('jenis_sertifikat', 'id_jenis')],
        ]);
        $type = isset($validated['jenis'])
            ? JenisSertifikat::query()->findOrFail($validated['jenis'], ['id_jenis', 'kode'])
            : null;
        if ($type?->kode === 'SKILLIN') {
            return redirect()
                ->route('participants.index', ['jenis' => $type->id_jenis])
                ->with('error', 'Data peserta Pelatihan Skillin dikelola melalui sinkronisasi LMS.');
        }

        $import = new PesertaImport(isset($validated['jenis']) ? (int) $validated['jenis'] : null);
        Excel::import($import, $validated['file']);

        $selectedType = $validated['jenis'] ?? null;

        return redirect()->route('participants.index', $selectedType ? ['jenis' => $selectedType] : [])
            ->with('success', "{$import->importedCount()} data peserta berhasil diimpor.");
    }

    public function downloadTemplate(): BinaryFileResponse
    {
        return response()->download(
            resource_path('templates/template_data_peserta.xlsx'),
            'template_data_peserta.xlsx',
        );
    }

    private function participantRules(?Peserta $participant = null, bool $courseContext = false): array
    {
        $nisRule = Rule::unique('peserta', 'nis');
        if ($participant) {
            $nisRule->ignore($participant->getKey(), 'id_peserta');
        }

        return [
            'nama' => ['required', 'string', 'max:150'],
            'nis' => [
                $courseContext || $participant?->nis !== null ? 'required' : 'nullable',
                'regex:/^\d{1,32}$/D',
                $nisRule,
            ],
            'tempat_lahir' => ['nullable', 'string', 'max:100'],
            'tanggal_lahir' => ['nullable', 'date', 'before_or_equal:today'],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'asal_instansi' => ['nullable', 'string', 'max:150'],
        ];
    }
}
