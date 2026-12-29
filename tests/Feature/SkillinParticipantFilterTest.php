<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\SkillinCertificate;
use App\Models\SkillinProgram;
use App\Models\TemplateSertifikat;
use Database\Seeders\JenisSertifikatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class SkillinParticipantFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_skillin_participant_list_places_the_most_recently_issued_certificate_first(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $skillinType = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
            'has_template' => true,
        ]);
        $olderParticipant = $this->createCertifiedParticipant(55, 'Peserta Lebih Lama', $skillinType, $program, 21);
        $newerParticipant = $this->createCertifiedParticipant(56, 'Peserta Terbaru', $skillinType, $program, 22);
        SkillinCertificate::query()
            ->where('external_certificate_id', 21)
            ->update(['issued_at' => '2026-12-01', 'created_at' => '2026-12-01 09:00:00']);
        SkillinCertificate::query()
            ->where('external_certificate_id', 22)
            ->update(['issued_at' => '2026-12-02', 'created_at' => '2026-12-02 09:00:00']);
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Ordering Test',
            'username' => 'admin-skillin-ordering-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.index', [
                'jenis' => $skillinType->id_jenis,
                'program' => $program->id,
            ]))
            ->assertOk()
            ->assertViewHas('participants', fn ($participants) => $participants->getCollection()
                ->pluck('id_peserta')
                ->all() === [$newerParticipant->id_peserta, $olderParticipant->id_peserta]
            );
    }

    public function test_admin_can_filter_skillin_participants_by_lms_program_and_issue_page_exposes_program_filter(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $skillinType = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $firstProgram = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
            'has_template' => true,
        ]);
        $secondProgram = SkillinProgram::query()->create([
            'external_program_id' => 702,
            'name' => 'Pelatihan Kedua',
            'has_template' => true,
        ]);
        $emptyProgram = SkillinProgram::query()->create([
            'external_program_id' => 703,
            'name' => 'Pelatihan Tanpa Peserta Bersertifikat',
            'has_template' => true,
        ]);
        $firstParticipant = $this->createCertifiedParticipant(55, 'Peserta Pertama', $skillinType, $firstProgram, 21);
        $this->createCertifiedParticipant(56, 'Peserta Kedua', $skillinType, $secondProgram, 22);
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Filter Test',
            'username' => 'admin-skillin-filter-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.index', [
                'jenis' => $skillinType->id_jenis,
                'program' => $firstProgram->id,
            ]))
            ->assertOk()
            ->assertSee('Program LMS')
            ->assertSee('data-skillin-live-refresh', false)
            ->assertSee('Pelatihan Pertama')
            ->assertSee('Lihat')
            ->assertSee('Unduh PDF')
            ->assertDontSee('Tambah Peserta')
            ->assertDontSee('Unduh Template')
            ->assertViewHas('participants', fn ($participants) => $participants->total() === 1
                && $participants->first()->is($firstParticipant)
            );

        $this->actingAs($admin)
            ->get(route('participants.index', [
                'jenis' => $skillinType->id_jenis,
                'program' => $emptyProgram->id,
            ]))
            ->assertOk()
            ->assertSee('Pelatihan Tanpa Peserta Bersertifikat')
            ->assertSee('Belum ada peserta yang memiliki sertifikat pada program ini.')
            ->assertViewHas('participants', fn ($participants) => $participants->total() === 0);

        TemplateSertifikat::query()->create([
            'id_jenis' => $skillinType->id_jenis,
            'nama_template' => 'Template Skillin',
            'berkas_desain' => 'certificate-templates/skillin.png',
            'konfigurasi_posisi' => [],
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-issues.create'))
            ->assertOk()
            ->assertSee('Filter program Skillin')
            ->assertSee('data-skillin-program-filter', false)
            ->assertSee('data-skillin-participant="true"', false)
            ->assertSee('data-skillin-program-ids="'.$firstProgram->id.'"', false)
            ->assertSee('Pelatihan Kedua');
    }

    public function test_all_programs_offers_a_certificate_picker_for_participants_with_multiple_lms_certificates(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $skillinType = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $firstProgram = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
            'has_template' => true,
        ]);
        $secondProgram = SkillinProgram::query()->create([
            'external_program_id' => 702,
            'name' => 'Pelatihan Kedua',
            'has_template' => true,
        ]);
        $participant = $this->createCertifiedParticipant(55, 'Peserta Pertama', $skillinType, $firstProgram, 21);
        SkillinCertificate::query()->create([
            'external_certificate_id' => 23,
            'id_peserta' => $participant->getKey(),
            'skillin_program_id' => $secondProgram->getKey(),
            'issued_at' => '2026-12-02',
        ]);
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Certificate Picker Test',
            'username' => 'admin-skillin-certificate-picker-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $skillinType->id_jenis]))
            ->assertOk()
            ->assertSee('data-open-skillin-certificate-dialog', false)
            ->assertSee('Sertifikat Peserta Pertama')
            ->assertSee('Pelatihan Pertama')
            ->assertSee('Pelatihan Kedua');
    }

    public function test_lms_skillin_participants_cannot_be_edited_or_deleted_locally(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $participant = Peserta::query()->create([
            'lms_skillin_user_id' => 55,
            'sumber' => 'skillin',
            'status_sumber' => 'certificate_issued',
            'nama' => 'Peserta Bersertifikat',
            'email' => 'peserta@example.test',
        ]);
        $type = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Read Only Test',
            'username' => 'admin-skillin-read-only-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.edit', $participant))
            ->assertRedirect(route('participants.index'))
            ->assertSessionHas('error');

        $this->put(route('participants.update', $participant), [
            'jenis' => $type->id_jenis,
            'nama' => 'Nama Lokal yang Tidak Boleh Menimpa',
        ])->assertRedirect(route('participants.index', ['jenis' => $type->id_jenis]));

        $this->delete(route('participants.destroy', $participant), [
            'jenis' => $type->id_jenis,
        ])->assertRedirect(route('participants.index', ['jenis' => $type->id_jenis]));

        $this->assertDatabaseHas('peserta', [
            'id_peserta' => $participant->id_peserta,
            'nama' => 'Peserta Bersertifikat',
        ]);
    }

    public function test_skillin_participants_cannot_be_added_or_imported_manually(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $type = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Import Test',
            'username' => 'admin-skillin-import-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->post(route('participants.store'), [
                'jenis' => $type->id_jenis,
                'nama' => 'Peserta Manual',
                'email' => 'manual@example.test',
            ])
            ->assertRedirect(route('participants.index', ['jenis' => $type->id_jenis]))
            ->assertSessionHas('error');

        $this->post(route('participants.import'), [
            'jenis' => $type->id_jenis,
            'file' => UploadedFile::fake()->create('peserta.csv', 10, 'text/csv'),
        ])
            ->assertRedirect(route('participants.index', ['jenis' => $type->id_jenis]))
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('peserta', ['email' => 'manual@example.test']);
        $this->assertDatabaseCount('peserta', 0);
    }

    private function createCertifiedParticipant(
        int $lmsUserId,
        string $name,
        JenisSertifikat $type,
        SkillinProgram $program,
        int $certificateId,
    ): Peserta {
        $participant = Peserta::query()->create([
            'lms_skillin_user_id' => $lmsUserId,
            'sumber' => 'skillin',
            'status_sumber' => 'certificate_issued',
            'nama' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        ]);
        $participant->jenisSertifikat()->attach($type->id_jenis);
        SkillinCertificate::query()->create([
            'external_certificate_id' => $certificateId,
            'id_peserta' => $participant->id_peserta,
            'skillin_program_id' => $program->id,
            'issued_at' => '2026-12-01',
        ]);

        return $participant;
    }
}
