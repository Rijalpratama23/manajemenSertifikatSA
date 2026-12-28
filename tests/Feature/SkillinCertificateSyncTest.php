<?php

namespace Tests\Feature;

use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\SkillinProgram;
use App\Services\SkillinCertificateSyncService;
use Database\Seeders\JenisSertifikatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SkillinCertificateSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_imports_certified_users_and_programs_idempotently_across_cursor_pages(): void
    {
        $this->seed(JenisSertifikatSeeder::class);
        config([
            'services.lms_skillin.base_url' => 'https://lms.example.test',
            'services.lms_skillin.api_token' => 'test-skillin-api-token',
        ]);
        SkillinProgram::query()->create([
            'external_program_id' => 700,
            'name' => 'Program Tanpa Template',
            'has_template' => true,
        ]);

        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (str_ends_with((string) $path, '/programs')) {
                return Http::response([
                    'success' => true,
                    'data' => [
                        ['program_id' => 701, 'program_name' => 'Pelatihan Pertama'],
                        ['program_id' => 702, 'program_name' => 'Pelatihan Kedua'],
                        ['program_id' => 703, 'program_name' => 'Pelatihan Tanpa Peserta Bersertifikat'],
                    ],
                ]);
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $records = isset($query['cursor'])
                ? [[
                    'certificate_id' => 22,
                    'student_id' => 55,
                    'student_name' => 'Peserta Bersertifikat',
                    'email' => 'peserta@example.test',
                    'program_id' => 702,
                    'program_name' => 'Pelatihan Kedua',
                    'issued_at' => '2026-12-02',
                ]]
                : [[
                    'certificate_id' => 21,
                    'student_id' => 55,
                    'student_name' => 'Peserta Bersertifikat',
                    'email' => 'peserta@example.test',
                    'program_id' => 701,
                    'program_name' => 'Pelatihan Pertama',
                    'issued_at' => '2026-12-01',
                ]];

            return Http::response([
                'success' => true,
                'data' => $records,
                'pagination' => [
                    'has_more_pages' => ! isset($query['cursor']),
                    'next_cursor' => isset($query['cursor']) ? null : '21',
                ],
            ]);
        });

        $sync = app(SkillinCertificateSyncService::class);
        $firstSummary = $sync->syncAll();
        $secondSummary = $sync->syncAll();

        $this->assertSame([
            'programs' => 3,
            'certificates' => 2,
            'participants' => 1,
        ], $firstSummary);
        $this->assertSame($firstSummary, $secondSummary);
        $this->assertDatabaseCount('skillin_programs', 4);
        $this->assertDatabaseHas('skillin_programs', [
            'external_program_id' => 700,
            'has_template' => false,
        ]);
        $this->assertDatabaseCount('skillin_certificates', 2);
        $this->assertDatabaseCount('peserta', 1);
        $this->assertDatabaseHas('skillin_programs', [
            'external_program_id' => 703,
            'has_template' => true,
        ]);
        $this->assertDatabaseHas('peserta', [
            'lms_skillin_user_id' => 55,
            'sumber' => 'skillin',
            'nama' => 'Peserta Bersertifikat',
        ]);

        $participant = Peserta::query()->where('lms_skillin_user_id', 55)->firstOrFail();
        $this->assertEqualsCanonicalizing(
            [701, 702],
            $participant->skillinPrograms()->pluck('skillin_programs.external_program_id')->all(),
        );
        $this->assertDatabaseHas('peserta_jenis_sertifikat', [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => JenisSertifikat::query()->where('kode', 'SKILLIN')->value('id_jenis'),
        ]);
        Http::assertSent(fn (Request $request) => $request->header('Authorization') === ['Bearer test-skillin-api-token']
        );
    }
}
