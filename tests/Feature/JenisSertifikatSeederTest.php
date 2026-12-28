<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\SkillinCertificate;
use App\Models\SkillinProgram;
use Database\Seeders\JenisSertifikatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JenisSertifikatSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_skillin_certificate_type_is_seeded_once_and_available_in_participant_navigation(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        $this->seed(JenisSertifikatSeeder::class);

        $this->assertDatabaseCount('jenis_sertifikat', 6);
        $this->assertDatabaseHas('jenis_sertifikat', [
            'kode' => 'SKILLIN',
            'nama_jenis' => 'Pelatihan Skillin',
            'aktif' => true,
        ]);

        $type = JenisSertifikat::query()->where('kode', 'SKILLIN')->firstOrFail();
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
        ]);
        $admin = Admin::query()->create([
            'nama' => 'Admin Skillin Test',
            'username' => 'admin-skillin-type-test',
            'password_hash' => 'password',
        ]);
        $skillinParticipant = Peserta::query()->create([
            'nama' => 'Peserta Skillin',
            'email' => 'skillin@example.test',
            'lms_skillin_user_id' => 55,
            'sumber' => 'skillin',
        ]);
        $skillinParticipant->jenisSertifikat()->attach($type->id_jenis);
        SkillinCertificate::query()->create([
            'external_certificate_id' => 21,
            'id_peserta' => $skillinParticipant->id_peserta,
            'skillin_program_id' => $program->id,
            'issued_at' => '2026-12-01',
        ]);
        Peserta::query()->create([
            'nama' => 'Peserta Jenis Lain',
            'email' => 'lain@example.test',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $type->id_jenis]))
            ->assertOk()
            ->assertSee('Pelatihan Skillin')
            ->assertSee('Peserta Skillin')
            ->assertViewHas('participants', fn ($participants) => $participants->total() === 1
                && $participants->first()->is($skillinParticipant)
            )
            ->assertViewHas('certificateTypes', fn ($types) => $types->contains(
                fn (JenisSertifikat $candidate) => $candidate->is($type),
            ));
    }
}
