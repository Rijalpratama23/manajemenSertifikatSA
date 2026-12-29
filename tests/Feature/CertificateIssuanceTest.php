<?php

namespace Tests\Feature;

use App\Jobs\GenerateCertificatePdf;
use App\Models\Admin;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\Sertifikat;
use App\Models\TemplateSertifikat;
use App\Services\CertificatePdfService;
use App\Services\CourseAssessmentCatalog;
use App\Services\SubotTrainerDirectory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;
use ZipArchive;

class CertificateIssuanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_issue_certificate_and_download_its_private_pdf(): void
    {
        Storage::fake('local');
        config(['certificate-issuance.pdf_disk' => 'certificate-pdfs']);
        Storage::fake('certificate-pdfs');
        Queue::fake();
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'nis' => '202500123',
            'email' => 'doni@example.test',
            'asal_instansi' => 'SMKN 1 Bandung',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'konfigurasi_posisi' => [
                'nama' => ['x' => 37.5, 'y' => 62, 'size' => 28, 'visible' => true],
            ],
            'aktif' => true,
        ]);

        $issuancePage = $this->actingAs($admin)->get(route('certificate-issues.create'));
        $issuancePage
            ->assertOk()
            ->assertSee('Terbitkan Sertifikat')
            ->assertSee('Doni Prasetyo')
            ->assertSee('name="nomor_sertifikat"', false)
            ->assertSee('Nomor sertifikat')
            ->assertSee('Cari nama atau NIS peserta')
            ->assertSee('data-issuance-participant-search', false)
            ->assertSee('data-issuance-participant-suggestions', false)
            ->assertSee('data-participant-nis="202500123"', false)
            ->assertSee('Template Magang')
            ->assertSee('data-template-positions=', false)
            ->assertSee('data-preview-position="foto"', false)
            ->assertSee('37.5');

        $response = $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'MAGANG/2026/0123',
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
                'durasi' => '3 bulan',
            ],
            'deskripsi' => 'Telah menyelesaikan program magang dengan baik.',
        ]);

        $response->assertRedirect(route('certificate-issues.create', ['batch' => 1]));
        $certificate = Sertifikat::query()->firstOrFail();
        $this->assertSame('MAGANG/2026/0123', $certificate->nomor_sertifikat);
        $this->assertSame($admin->id_admin, $certificate->id_admin);
        $this->assertSame($template->id_template, $certificate->id_template);
        $this->assertSame('Software Developer', $certificate->data_pendukung['posisi']);
        $this->assertSame('3 bulan', $certificate->durasi);
        $this->assertSame(Sertifikat::PDF_STATUS_PENDING, $certificate->pdf_status);
        $this->assertNull($certificate->berkas_pdf);
        Queue::assertPushed(GenerateCertificatePdf::class, 1);
        $this->mock(CertificatePdfService::class, function (MockInterface $mock) {
            $mock->shouldReceive('render')->once()->andReturn('%PDF-test');
        });
        Queue::pushed(GenerateCertificatePdf::class)->first()
            ->handle(app(CertificatePdfService::class));
        $certificate->refresh();
        $this->assertSame(Sertifikat::PDF_STATUS_COMPLETED, $certificate->pdf_status);
        Storage::disk('certificate-pdfs')->assertExists($certificate->berkas_pdf);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create', ['batch' => 1]))
            ->assertOk()
            ->assertSee('Sertifikat berhasil diterbitkan')
            ->assertSee($certificate->nomor_sertifikat)
            ->assertSee('Hasil PDF');

        $this->get(route('certificate-issues.preview', $certificate))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="Doni-Prasetyo-MAGANG-2026-0123.pdf"');

        $this->actingAs($admin)
            ->get(route('certificate-issues.download', $certificate))
            ->assertOk()
            ->assertDownload('Doni-Prasetyo-MAGANG-2026-0123.pdf');

        $this->get(route('certificates.verify', $certificate->token_publik))
            ->assertOk()
            ->assertSee($certificate->nomor_sertifikat)
            ->assertSee($participant->nama)
            ->assertSee('Sertifikat ditemukan')
            ->assertSee(route('certificates.verify.pdf', $certificate->token_publik))
            ->assertSee(route('certificates.verify.download', $certificate->token_publik))
            ->assertDontSee($participant->email);

        $this->get(route('certificates.verify.pdf', $certificate->token_publik))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="MAGANG-2026-0123.pdf"');

        $this->get(route('certificates.verify.download', $certificate->token_publik))
            ->assertOk()
            ->assertDownload('MAGANG-2026-0123.pdf');
    }

    public function test_issue_page_requires_an_authenticated_admin(): void
    {
        $this->get(route('certificate-issues.create'))->assertRedirect(route('login'));
    }

    public function test_course_assessment_catalog_uses_level_specific_rubrics(): void
    {
        $catalog = app(CourseAssessmentCatalog::class);
        $basicDesign = $catalog->templateForLevel('  basic   desain grafis ');
        $advancedDesign = $catalog->templateForLevel('Advance Desain Grafis');

        $this->assertSame('Desain Grafis Basic', $basicDesign['title']);
        $this->assertCount(6, $basicDesign['criteria']);
        $this->assertSame('Desain Grafis Advance', $advancedDesign['title']);
        $this->assertCount(8, $advancedDesign['criteria']);
        $this->assertNull($catalog->templateForLevel('Mblock'));
    }

    public function test_course_certificate_prestasi_is_a_select_with_fixed_choices(): void
    {
        $this->useSubotLevels(['Basic 3']);
        $this->mock(SubotTrainerDirectory::class, function (MockInterface $mock) {
            $mock->shouldReceive('availableTrainers')->once()->andReturn(collect([
                ['id' => 17, 'nama' => 'Trainer Test'],
            ]));
        });
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-prestasi-test',
            'password_hash' => 'password',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create'))
            ->assertOk()
            ->assertSee('<select', false)
            ->assertSee('name="data_pendukung[prestasi]"', false)
            ->assertSee('<option value="Baik"', false)
            ->assertSee('<option value="Sangat Baik"', false)
            ->assertSee('Trainer Test')
            ->assertSee('name="data_pendukung[tanggal_ttd]"', false)
            ->assertSee('type="date"', false)
            ->assertSee('data-assessment-level="basic 3"', false)
            ->assertSee('data-assessment-add', false)
            ->assertSee('data-assessment-menu-toggle', false)
            ->assertSee('data-assessment-edit', false)
            ->assertSee('data-assessment-delete', false)
            ->assertSee('name="assessment_items[__INDEX__][label]"', false)
            ->assertSeeInOrder([
                'data-support-key="level"',
                'data-support-key="tahun_ajaran"',
                'data-support-key="prestasi"',
                'data-support-key="nama_kursus"',
            ], false)
            ->assertSee('name="assessment_items[0][grade]"', false);
    }

    public function test_course_issue_page_explains_when_no_trainer_signature_is_available(): void
    {
        $this->useSubotLevels(['Basic 3']);
        $this->mock(SubotTrainerDirectory::class, function (MockInterface $mock) {
            $mock->shouldReceive('availableTrainers')->once()->andReturn(collect());
        });
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-no-trainer-test',
            'password_hash' => 'password',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create'))
            ->assertOk()
            ->assertSee('Tanda tangan trainer belum tersedia')
            ->assertSee('Belum ada trainer dengan tanda tangan JPG/PNG yang dapat diakses dari Manajemen Subot.');
    }

    public function test_course_certificate_saves_level_assessment_and_subot_trainer_snapshot(): void
    {
        $this->useSubotLevels(['Basic 3']);
        Queue::fake();
        Storage::fake('local');
        $snapshotAttempts = 0;
        $this->mock(SubotTrainerDirectory::class, function (MockInterface $mock) use (&$snapshotAttempts) {
            $mock->shouldReceive('findForIssuance')
                ->twice()
                ->with(17)
                ->andReturn((object) [
                    'id' => 17,
                    'nama' => 'Trainer Test',
                    'ttd' => 'signature.png',
                ]);
            $mock->shouldReceive('snapshotSignature')
                ->twice()
                ->andReturnUsing(static function () use (&$snapshotAttempts): string {
                    $snapshotAttempts++;

                    if ($snapshotAttempts === 1) {
                        throw new \RuntimeException('Subot trainer API mengembalikan HTTP 404.');
                    }

                    return 'certificate-trainer-signatures/17-snapshot.png';
                });
        });

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-assessment-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'nis' => '202500123',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);

        $issuanceData = [
            'id_peserta' => [$participant->id_peserta],
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'KURSUS/2026/0001',
            'tanggal_terbit' => '2026-12-22',
            'periode_mulai' => '2026-10-01',
            'periode_selesai' => '2026-12-22',
            'trainer_id' => 17,
            'data_pendukung' => [
                'nama_kursus' => 'Robotika',
                'tahun_ajaran' => '2026-2027',
                'prestasi' => 'Baik',
                'level' => 'Basic 3',
                'kota_terbit' => 'Sukabumi',
                'tanggal_ttd' => '2026-12-20',
                'penyelenggara' => 'Sukarobot Academy',
                'nilai' => '',
            ],
            'assessment_items' => [
                ['label' => 'Pemrograman Robotik', 'grade' => 'B'],
                ['label' => 'Creativity', 'grade' => 'C'],
                ['label' => 'Logic Thinking', 'grade' => 'A'],
                ['label' => 'Problem Solving', 'grade' => 'B'],
                ['label' => 'Presentation Project', 'grade' => 'A'],
                ['label' => 'Project Akhir', 'grade' => 'A'],
            ],
        ];
        $invalidGradeData = $issuanceData;
        $invalidGradeData['assessment_items'][0]['grade'] = 'Z';
        $invalidLabelData = $issuanceData;
        $invalidLabelData['assessment_items'][5]['label'] = '   ';
        $emptyAssessmentData = $issuanceData;
        $emptyAssessmentData['assessment_items'] = [];
        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $invalidGradeData)
            ->assertSessionHasErrors('assessment_items.0.grade');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $invalidLabelData)
            ->assertSessionHasErrors('assessment_items.5.label');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $emptyAssessmentData)
            ->assertSessionHasErrors('assessment_items');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $issuanceData)
            ->assertSessionHasErrors('trainer_id');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $issuanceData)
            ->assertRedirect(route('certificate-issues.create', ['batch' => 1]));

        $certificate = Sertifikat::query()->firstOrFail();
        $this->assertSame('Basic 3', $certificate->data_pendukung['assessment']['level']);
        $this->assertSame('2026-12-20', $certificate->data_pendukung['tanggal_ttd']);
        $this->assertCount(6, $certificate->data_pendukung['assessment']['criteria']);
        $this->assertSame('Pemrograman Robotik', $certificate->data_pendukung['assessment']['criteria'][0]['label']);
        $this->assertSame('B', $certificate->data_pendukung['assessment']['criteria'][0]['grade']);
        $this->assertSame('Project Akhir', $certificate->data_pendukung['assessment']['criteria'][5]['label']);
        $this->assertSame('A', $certificate->data_pendukung['assessment']['criteria'][5]['grade']);
        $this->assertSame(17, $certificate->data_pendukung['trainer']['id']);
        $this->assertSame('Trainer Test', $certificate->data_pendukung['trainer']['name']);
        $this->assertSame(
            'certificate-trainer-signatures/17-snapshot.png',
            $certificate->data_pendukung['trainer']['signature_path'],
        );
        Queue::assertPushed(GenerateCertificatePdf::class, 1);
    }

    public function test_course_certificate_allows_a_different_course_but_rejects_the_same_course_and_level(): void
    {
        $this->useSubotLevels(['Basic 3', 'Basic 2']);
        Queue::fake();
        $this->mock(SubotTrainerDirectory::class, function (MockInterface $mock) {
            $mock->shouldReceive('findForIssuance')
                ->times(3)
                ->with(17)
                ->andReturn((object) ['id' => 17, 'nama' => 'Trainer Test']);
            $mock->shouldReceive('snapshotSignature')
                ->times(3)
                ->andReturn('certificate-trainer-signatures/17-snapshot.png');
        });

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-repeat-certificate-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'nis' => '202500123',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);
        Sertifikat::query()->create([
            'nomor_sertifikat' => 'KURSUS/2026/0001',
            'token_publik' => str_repeat('d', 64),
            'kode_verifikasi' => 'ABCDEF000001',
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_admin' => $admin->id_admin,
            'id_template' => $template->id_template,
            'periode_mulai' => '2026-10-01',
            'periode_selesai' => '2026-12-22',
            'tanggal_terbit' => '2026-12-22',
            'status' => Sertifikat::STATUS_AKTIF,
            'data_pendukung' => [
                'nama_kursus' => 'Robotika',
                'level' => 'Basic 3',
            ],
        ]);

        $issuanceData = [
            'id_peserta' => [$participant->id_peserta],
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'KURSUS/2026/0002',
            'tanggal_terbit' => '2026-12-23',
            'periode_mulai' => '2026-10-01',
            'periode_selesai' => '2026-12-23',
            'trainer_id' => 17,
            'data_pendukung' => [
                'nama_kursus' => 'Desain 3D',
                'tahun_ajaran' => '2026-2027',
                'prestasi' => 'Baik',
                'level' => 'Basic 3',
                'kota_terbit' => 'Sukabumi',
                'tanggal_ttd' => '2026-12-20',
            ],
            'assessment_items' => [
                ['label' => 'Pemrograman Robotik', 'grade' => 'B'],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $issuanceData)
            ->assertRedirect(route('certificate-issues.create', ['batch' => 1]));
        $this->assertDatabaseCount('sertifikat', 2);

        $sameCourseDifferentLevel = $issuanceData;
        $sameCourseDifferentLevel['nomor_sertifikat'] = 'KURSUS/2026/0003';
        $sameCourseDifferentLevel['data_pendukung']['nama_kursus'] = 'Robotika';
        $sameCourseDifferentLevel['data_pendukung']['level'] = 'Basic 2';
        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $sameCourseDifferentLevel)
            ->assertRedirect(route('certificate-issues.create', ['batch' => 1]));
        $this->assertDatabaseCount('sertifikat', 3);

        $duplicateData = $sameCourseDifferentLevel;
        $duplicateData['nomor_sertifikat'] = 'KURSUS/2026/0004';
        $duplicateData['data_pendukung']['nama_kursus'] = '  robotika ';
        $duplicateData['data_pendukung']['level'] = 'Basic 2';
        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), $duplicateData)
            ->assertSessionHasErrors('id_peserta');
        $this->assertDatabaseCount('sertifikat', 3);
    }

    public function test_course_certificate_pdf_contains_front_and_assessment_pages(): void
    {
        Storage::fake('local');
        $signature = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r4sAAAAASUVORK5CYII=');
        $background = imagecreatetruecolor(2500, 1800);
        $backgroundColor = imagecolorallocate($background, 245, 245, 245);
        imagefill($background, 0, 0, $backgroundColor);
        ob_start();
        imagepng($background);
        $largeBackground = ob_get_clean();
        imagedestroy($background);
        Storage::disk('local')->put('certificate-templates/course.png', $largeBackground);
        Storage::disk('local')->put('certificate-trainer-signatures/17-snapshot.png', $signature);

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-pdf-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'nis' => '202500123',
            'tempat_lahir' => 'Sukabumi',
            'tanggal_lahir' => '2012-01-02',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);
        $certificate = Sertifikat::query()->create([
            'nomor_sertifikat' => 'KURSUS/2026/0099',
            'token_publik' => str_repeat('a', 64),
            'kode_verifikasi' => 'ABCDEF123456',
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_admin' => $admin->id_admin,
            'id_template' => $template->id_template,
            'periode_mulai' => '2026-10-01',
            'periode_selesai' => '2026-12-22',
            'tanggal_terbit' => '2026-12-22',
            'status' => Sertifikat::STATUS_AKTIF,
            'pdf_status' => Sertifikat::PDF_STATUS_PENDING,
            'deskripsi' => 'Telah menyelesaikan kursus Robotika.',
            'data_pendukung' => [
                'nama_kursus' => 'Robotika',
                'tahun_ajaran' => '2026-2027',
                'level' => 'Desain Grafis Advance',
                'prestasi' => 'Sangat Baik',
                'kota_terbit' => 'Sukabumi',
                'tanggal_ttd' => '2026-12-20',
                'assessment' => [
                    'level' => 'Desain Grafis Advance',
                    'criteria' => [
                        ['key' => 'prinsip_dasar_desain', 'label' => 'Mengaplikasikan Prinsip Dasar Desain', 'grade' => 'A'],
                        ['key' => 'design_brief', 'label' => 'Menerapkan Design Brief', 'grade' => 'B'],
                        ['key' => 'software_desain', 'label' => 'Mengoperasikan Perangkat Lunak Desain', 'grade' => 'A'],
                        ['key' => 'karya_desain', 'label' => 'Menciptakan Karya Desain', 'grade' => 'B'],
                        ['key' => 'strategi_desain', 'label' => 'Menetapkan Strategi Desain', 'grade' => 'A'],
                        ['key' => 'konsep_desain', 'label' => 'Menetapkan Konsep Desain', 'grade' => 'B'],
                        ['key' => 'presentasi_karya', 'label' => 'Mempresentasikan Karya Desain', 'grade' => 'A'],
                        ['key' => 'prinsip_dasar_desain_ulang', 'label' => 'Mengaplikasikan Prinsip Dasar Desain', 'grade' => 'B'],
                        ['key' => 'custom_1', 'label' => 'Project Akhir', 'grade' => 'A'],
                        ['key' => 'custom_2', 'label' => 'Kreativitas Proyek', 'grade' => 'B'],
                        ['key' => 'custom_3', 'label' => 'Kerapian Proyek', 'grade' => 'A'],
                        ['key' => 'custom_4', 'label' => 'Dokumentasi Proyek', 'grade' => 'B'],
                        ['key' => 'custom_5', 'label' => 'Presentasi Proyek', 'grade' => 'A'],
                    ],
                ],
                'trainer' => [
                    'id' => 17,
                    'name' => 'Trainer Test',
                    'signature_path' => 'certificate-trainer-signatures/17-snapshot.png',
                ],
            ],
        ])->load(['peserta', 'jenis', 'template']);

        $html = view('certificates.pdf', [
            'sertifikat' => $certificate,
            'background' => 'data:image/png;base64,',
            'qrCode' => 'data:image/png;base64,',
            'courseCertificate' => true,
            'trainerSignature' => 'data:image/png;base64,',
        ])->render();
        $this->assertSame(2, substr_count($html, '<main class="course-assessment-page">'));
        $this->assertStringContainsString('class="participant-identity"', $html);
        $this->assertStringContainsString('.participant-identity table { margin: 0 auto; border-collapse: collapse; }', $html);
        $this->assertStringContainsString('.participant-identity td { padding: 0 1.5mm 1.5mm 0; vertical-align: top; text-align: left; }', $html);
        $this->assertStringContainsString('<td>Nama</td>', $html);
        $this->assertStringContainsString('<td>Nomor Induk</td>', $html);
        $this->assertStringContainsString('DAFTAR NILAI', $html);
        $this->assertStringContainsString('Lanjutan', $html);
        $this->assertStringContainsString('Project Akhir', $html);
        $this->assertStringContainsString('.course-assessment-identity { position: absolute; top: 22mm; left: 11.5%; width: 42%; border-collapse: collapse; font-size: 12pt; font-weight: bold; }', $html);
        $this->assertStringContainsString('.course-assessment-table { position: absolute; top: 62mm; left: 11.5%; width: 78%; border-collapse: collapse; table-layout: fixed; }', $html);
        $this->assertStringContainsString('.course-assessment-signatures { position: absolute; top: 141mm; left: 11.5%; width: 78%; height: 32mm; border-collapse: collapse; text-align: center; }', $html);
        $this->assertStringContainsString('.course-assessment-signatures td { width: 50%; height: 32mm; padding: 0 2mm 1mm; vertical-align: bottom; }', $html);
        $this->assertStringContainsString('.course-assessment-student-signature { position: relative; left: -30mm; }', $html);
        $this->assertStringContainsString('.course-assessment-trainer-signature { position: relative; left: 30mm; }', $html);
        $this->assertStringContainsString('.course-assessment-signature-image { display: block; width: 34mm; height: 13mm; margin: 0 auto; object-fit: contain; }', $html);
        $this->assertStringContainsString('.course-assessment-signature-role { display: block; margin-top: 0.5mm; line-height: 1.1; }', $html);
        $this->assertStringContainsString('class="course-assessment-signature-name"', $html);
        $this->assertStringContainsString('Trainer', $html);
        $this->assertStringNotContainsString('Level Pembelajaran', $html);
        $this->assertStringNotContainsString('Tempat, Tanggal Lahir', $html);
        $this->assertStringNotContainsString('Standar Nilai:', $html);
        $this->assertStringNotContainsString('FORMAT PENILAIAN SERTIFIKAT KELULUSAN', $html);
        $this->assertStringContainsString('<strong>Sangat Baik</strong>', $html);
        $this->assertStringContainsString('<strong>Desain Grafis Advance</strong>', $html);
        $this->assertStringContainsString('class="director-name"', $html);
        $this->assertStringContainsString('text-decoration: underline;', $html);
        $this->assertStringContainsString('>Japar Sidik</div>', $html);
        $this->assertStringContainsString('top: 176.40mm; left: 148.50mm;', $html);
        $this->assertStringContainsString('Direktur Sukarobot Academy Menyatakan Bahwa :', $html);
        $this->assertStringContainsString('class="director-title"', $html);
        $this->assertStringContainsString('Direktur Sukarobot Academy</div>', $html);
        $this->assertStringContainsString('top: 165.90mm; left: 148.50mm;', $html);
        $this->assertStringContainsString('No : KURSUS/2026/0099</div>', $html);
        $this->assertStringNotContainsString('diberikan kepada', $html);
        $this->assertStringNotContainsString('Nomor: KURSUS/2026/0099', $html);
        $this->assertStringContainsString('20 Desember 2026', $html);
        $this->assertStringContainsString('font-family: "Times New Roman", Times, serif;', $html);

        $pdf = app(CertificatePdfService::class)->render($certificate);

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/BaseFont /Times-Roman', $pdf);
        preg_match_all('/\/Type\s*\/Page\b/', $pdf, $pages);
        $this->assertCount(3, $pages[0]);
    }

    public function test_manual_certificate_numbers_are_required_unique_and_batch_numbers_need_a_numeric_suffix(): void
    {
        Queue::fake();
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-manual-number-test',
            'password_hash' => 'password',
        ]);
        $participants = collect(['Peserta Satu', 'Peserta Dua'])->map(
            fn ($name) => Peserta::query()->create(['nama' => $name]),
        );
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);
        $request = [
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
                'durasi' => '3 bulan',
            ],
            'deskripsi' => 'Telah menyelesaikan program magang.',
        ];

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), [
                ...$request,
                'id_peserta' => [$participants[0]->id_peserta],
            ])
            ->assertSessionHasErrors('nomor_sertifikat');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->actingAs($admin)
            ->post(route('certificate-issues.store'), [
                ...$request,
                'id_peserta' => $participants->pluck('id_peserta')->all(),
                'nomor_sertifikat' => 'MAGANG/2026/START',
            ])
            ->assertSessionHasErrors('nomor_sertifikat');
        $this->assertDatabaseCount('sertifikat', 0);

        $this->post(route('certificate-issues.store'), [
            ...$request,
            'id_peserta' => $participants[0]->id_peserta,
            'nomor_sertifikat' => 'MAGANG/2026/0001',
        ])->assertRedirect(route('certificate-issues.create', ['batch' => 1]));

        $this->post(route('certificate-issues.store'), [
            ...$request,
            'id_peserta' => $participants[1]->id_peserta,
            'nomor_sertifikat' => 'MAGANG/2026/0001',
        ])->assertSessionHasErrors('nomor_sertifikat');

        $this->assertDatabaseCount('sertifikat', 1);
    }

    public function test_pdf_generation_completes_immediately_when_certificate_queue_uses_sync(): void
    {
        Storage::fake('local');
        config(['queue.connections.certificate_pdfs.driver' => 'sync']);

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-sync-pdf-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'email' => 'doni@example.test',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);
        $this->mock(CertificatePdfService::class, function (MockInterface $mock) {
            $mock->shouldReceive('render')->once()->andReturn('%PDF-test');
        });

        $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'MAGANG/2026/0042',
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
                'durasi' => '3 bulan',
            ],
            'deskripsi' => 'Telah menyelesaikan program magang.',
        ])->assertRedirect(route('certificate-issues.create', ['batch' => 1]));

        $certificate = Sertifikat::query()->firstOrFail();
        $this->assertSame(Sertifikat::PDF_STATUS_COMPLETED, $certificate->pdf_status);
        Storage::disk('local')->assertExists($certificate->berkas_pdf);
    }

    public function test_certificate_pdf_queue_does_not_inherit_the_sync_default_queue_driver(): void
    {
        $this->assertSame('database', config('queue.connections.certificate_pdfs.driver'));
    }

    public function test_template_visibility_settings_hide_elements_from_the_certificate_output(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-template-visibility-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'email' => 'doni@example.test',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'konfigurasi_posisi' => [
                'judul' => ['visible' => false],
                'nama' => ['x' => 50.5, 'y' => 44.5, 'size' => 25],
                'qr' => ['visible' => false],
            ],
            'aktif' => true,
        ]);
        $certificate = Sertifikat::query()->create([
            'nomor_sertifikat' => 'MAGANG/2026/0001',
            'token_publik' => str_repeat('c', 64),
            'kode_verifikasi' => 'ABCDEF123456',
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_admin' => $admin->id_admin,
            'id_template' => $template->id_template,
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'tanggal_terbit' => '2026-10-28',
            'status' => Sertifikat::STATUS_AKTIF,
        ])->load(['peserta', 'jenis', 'template']);

        $html = view('certificates.pdf', [
            'sertifikat' => $certificate,
            'background' => 'data:image/png;base64,',
            'qrCode' => 'data:image/png;base64,',
        ])->render();

        $this->assertStringNotContainsString('SERTIFIKAT</div>', $html);
        $this->assertStringNotContainsString('alt="QR verifikasi"', $html);
        $this->assertStringContainsString(
            'top: 93.45mm; left: 149.99mm; width: 160mm; margin-left:-80mm; margin-top:-0.5em;',
            $html,
        );
        $this->assertStringContainsString($participant->nama, $html);
        $this->assertStringContainsString($certificate->nomor_sertifikat, $html);
    }

    public function test_public_verification_marks_cancelled_certificates_invalid_without_pdf_actions(): void
    {
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'email' => 'doni@example.test',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-cancelled-test',
            'password_hash' => 'password',
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);
        $certificate = Sertifikat::query()->create([
            'nomor_sertifikat' => 'MAGANG/2026/0001',
            'token_publik' => str_repeat('b', 64),
            'kode_verifikasi' => 'ABCDEF654321',
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_admin' => $admin->id_admin,
            'id_template' => $template->id_template,
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'tanggal_terbit' => '2026-10-28',
            'status' => Sertifikat::STATUS_DIBATALKAN,
        ]);

        $this->get(route('certificates.verify', $certificate->token_publik))
            ->assertOk()
            ->assertSee('Sertifikat tidak berlaku')
            ->assertDontSee('Unduh PDF');

        $this->get(route('certificates.verify.download', $certificate->token_publik))
            ->assertNotFound();
    }

    public function test_invalid_period_does_not_consume_a_certificate_number(): void
    {
        Storage::fake('local');
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'email' => 'doni@example.test',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);

        $response = $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'MAGANG/2026/0043',
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-11-30',
            'periode_selesai' => '2026-09-01',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
                'durasi' => '3 bulan',
            ],
            'deskripsi' => 'Sertifikat ujian kompetensi.',
        ]);

        $response->assertSessionHasErrors('periode_selesai');
        $this->assertDatabaseCount('sertifikat', 0);
    }

    public function test_admin_can_issue_certificates_to_multiple_selected_participants(): void
    {
        Storage::fake('local');
        config(['certificate-issuance.pdf_disk' => 'certificate-pdfs']);
        Storage::fake('certificate-pdfs');
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-batch-test',
            'password_hash' => 'password',
        ]);
        $participants = collect(['Doni Prasetyo', 'Siti Aminah'])
            ->merge(collect(range(3, 10))->map(fn ($number) => sprintf('Peserta %02d', $number)))
            ->map(fn ($name) => Peserta::query()->create([
                'nama' => $name,
                'email' => str_replace(' ', '.', strtolower($name)).'@example.test',
            ]));
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create'))
            ->assertOk()
            ->assertSee('name="id_peserta[]"', false)
            ->assertSee('Pilih semua peserta yang tampil')
            ->assertSee('Pilih jenis sertifikat untuk melihat peserta yang dapat dipilih.')
            ->assertSee('Instansi/perusahaan magang');

        $response = $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => $participants->pluck('id_peserta')->all(),
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => '0150-B-02/SUKAROBOT/2027',
            'tanggal_terbit' => '2025-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
                'durasi' => '3 bulan',
            ],
            'deskripsi' => 'Telah menyelesaikan program magang.',
        ]);

        $response->assertRedirect(route('certificate-issues.create', ['batch' => 1]));
        $this->assertDatabaseCount('sertifikat', 10);
        $certificates = Sertifikat::query()->orderBy('id_sertifikat')->get();
        $this->assertSame('0150-B-02/SUKAROBOT/2025', $certificates[0]->nomor_sertifikat);
        $this->assertSame('0151-B-02/SUKAROBOT/2025', $certificates[1]->nomor_sertifikat);
        $this->assertSame('0159-B-02/SUKAROBOT/2025', $certificates[9]->nomor_sertifikat);
        $this->assertSame('Telah menyelesaikan program magang.', $certificates[0]->deskripsi);
        $this->assertSame('Telah menyelesaikan program magang.', $certificates[1]->deskripsi);
        $this->assertSame(Sertifikat::PDF_STATUS_PENDING, $certificates[0]->pdf_status);
        $this->assertSame(Sertifikat::PDF_STATUS_PENDING, $certificates[1]->pdf_status);
        $this->assertSame(10, $certificates->count());
        $this->assertDatabaseCount('jobs', 10);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create', ['batch' => 1]))
            ->assertOk()
            ->assertSee('10 sertifikat berhasil disimpan.')
            ->assertSee('Doni Prasetyo')
            ->assertSee('Peserta 10')
            ->assertSee('PDF sedang diproses')
            ->assertSee('data-pdf-status-pending', false)
            ->assertDontSee(route('certificate-issues.download', $certificates[0]));
        $this->actingAs($admin)
            ->post(route('certificate-issues.download-batch'), [
                'certificate_ids' => $certificates->pluck('id_sertifikat')->all(),
            ])
            ->assertRedirect(route('certificate-issues.create', ['batch' => 1]))
            ->assertSessionHasErrors('download');

        if (class_exists(ZipArchive::class)) {
            $this->mock(CertificatePdfService::class, function (MockInterface $mock) {
                $mock->shouldReceive('render')->times(10)->andReturn('%PDF-test');
            });
            $missingPdfJob = DB::table('jobs')
                ->where('queue', 'certificate-pdfs')
                ->orderBy('id')
                ->first();
            DB::table('jobs')->where('id', $missingPdfJob->id)->delete();

            for ($index = 0; $index < 10; $index++) {
                $this->actingAs($admin)
                    ->post(route('certificate-issues.process-pending-pdf'))
                    ->assertOk()
                    ->assertJson([
                        'pending' => $index < 9,
                        'processed' => true,
                    ]);
            }
            $this->assertDatabaseCount('jobs', 0);

            $this->actingAs($admin)
                ->get(route('certificate-issues.create', ['batch' => 1]))
                ->assertOk()
                ->assertSee('Unduh semua PDF (ZIP)');

            $response = $this->actingAs($admin)->post(route('certificate-issues.download-batch'), [
                'certificate_ids' => $certificates->pluck('id_sertifikat')->all(),
            ]);
            $response->assertOk()->assertDownload('sertifikat-batch.zip');
            $archivePath = $response->baseResponse->getFile()->getPathname();

            try {
                $archive = new ZipArchive;
                self::assertTrue($archive->open($archivePath));
                self::assertSame(10, $archive->numFiles);
                self::assertSame('0150-B-02-SUKAROBOT-2025.pdf', $archive->getNameIndex(0));
                $archive->close();
            } finally {
                if (is_file($archivePath)) {
                    unlink($archivePath);
                }
            }
        }
    }

    public function test_internship_certificate_requires_a_duration(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-internship-validation-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Doni Prasetyo',
            'email' => 'doni@example.test',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'aktif' => true,
        ]);

        $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => [$participant->id_peserta],
            'id_jenis' => $type->id_jenis,
            'id_template' => $template->id_template,
            'nomor_sertifikat' => 'MAGANG/2026/0001',
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'instansi' => 'PT Sukarobot',
                'posisi' => 'Software Developer',
            ],
            'deskripsi' => 'Telah menyelesaikan program magang.',
        ])->assertSessionHasErrors('data_pendukung.durasi');

        $this->assertDatabaseCount('sertifikat', 0);

        $competencyType = JenisSertifikat::query()->create([
            'kode' => 'UJIKOM',
            'nama_jenis' => 'Uji Kompetensi',
            'aktif' => true,
        ]);
        $competencyTemplate = TemplateSertifikat::query()->create([
            'id_jenis' => $competencyType->id_jenis,
            'nama_template' => 'Template Ujikom',
            'berkas_desain' => 'certificate-templates/ujikom.png',
            'aktif' => true,
        ]);

        $this->actingAs($admin)->post(route('certificate-issues.store'), [
            'id_peserta' => [$participant->id_peserta],
            'id_jenis' => $competencyType->id_jenis,
            'id_template' => $competencyTemplate->id_template,
            'nomor_sertifikat' => 'UJIKOM-2026-0001',
            'tanggal_terbit' => '2026-10-28',
            'periode_mulai' => '2026-09-01',
            'periode_selesai' => '2026-11-30',
            'data_pendukung' => [
                'skema' => 'Teknisi Robotika',
                'bidang' => 'Otomasi dan robotika',
            ],
            'deskripsi' => 'Telah lulus uji kompetensi.',
        ])->assertSessionHasErrors('data_pendukung.nilai');

        $this->assertDatabaseCount('sertifikat', 0);
    }

    private function useSubotLevels(array $levels): void
    {
        config([
            'database.connections.subot' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => false,
            ],
        ]);
        DB::purge('subot');
        Schema::connection('subot')->create('data_levels', function (Blueprint $table) {
            $table->string('levels');
        });

        foreach ($levels as $level) {
            DB::connection('subot')->table('data_levels')->insert(['levels' => $level]);
        }
    }
}
