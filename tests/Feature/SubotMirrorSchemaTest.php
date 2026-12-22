<?php

namespace Tests\Feature;

use App\Models\SubotEnrollment;
use App\Models\SubotProgramCertificateMapping;
use App\Models\SubotReviewItem;
use App\Models\SubotSyncRun;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SubotMirrorSchemaTest extends TestCase
{
    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');

        Schema::create('peserta', function (Blueprint $table) {
            $table->increments('id_peserta');
            $table->string('nama');
        });
        Schema::create('jenis_sertifikat', function (Blueprint $table) {
            $table->increments('id_jenis');
            $table->string('kode', 10)->unique();
            $table->string('nama_jenis', 100);
            $table->boolean('aktif')->default(true);
        });
        Schema::create('admin', function (Blueprint $table) {
            $table->increments('id_admin');
            $table->string('nama', 100);
        });

        $files = [
            '2026_12_21_000001_create_subot_programs_table.php',
            '2026_12_21_000002_create_subot_levels_table.php',
            '2026_12_21_000003_create_subot_classes_table.php',
            '2026_12_21_000004_create_subot_enrollments_table.php',
            '2026_12_21_000005_create_subot_program_certificate_mappings_table.php',
            '2026_12_21_000006_create_subot_sync_runs_table.php',
            '2026_12_21_000007_create_subot_sync_checkpoints_table.php',
            '2026_12_21_000008_create_subot_review_items_table.php',
        ];

        foreach ($files as $file) {
            $migration = require database_path('migrations/'.$file);
            $migration->up();
            $this->migrations[] = $migration;
        }
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            $migration->down();
        }

        parent::tearDown();
    }

    public function test_all_eight_mirror_tables_exist(): void
    {
        foreach ([ 
            'subot_programs',
            'subot_levels',
            'subot_classes',
            'subot_enrollments',
            'subot_program_certificate_mappings',
            'subot_sync_runs',
            'subot_sync_checkpoints',
            'subot_review_items',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }
    }

    public function test_nullable_mapping_level_key_prevents_duplicate_program_and_level_mappings(): void
    {
        $jenisId = DB::table('jenis_sertifikat')->insertGetId([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);

        DB::table('subot_program_certificate_mappings')->insert([
            'source_system' => 'management_subot',
            'external_program_id' => 10,
            'external_level_id' => null,
            'id_jenis' => $jenisId,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(
            'N',
            DB::table('subot_program_certificate_mappings')
                ->where('external_level_id', null)
                ->value('mapping_level_key')
        );

        try {
            DB::table('subot_program_certificate_mappings')->insert([
                'source_system' => 'management_subot',
                'external_program_id' => 10,
                'external_level_id' => null,
                'id_jenis' => $jenisId,
                'aktif' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Mapping program duplikat harus ditolak.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        DB::table('subot_program_certificate_mappings')->insert([
            'source_system' => 'management_subot',
            'external_program_id' => 10,
            'external_level_id' => 2,
            'id_jenis' => $jenisId,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame(
            'L:2',
            DB::table('subot_program_certificate_mappings')
                ->where('external_level_id', 2)
                ->value('mapping_level_key')
        );

        try {
            DB::table('subot_program_certificate_mappings')->insert([
                'source_system' => 'management_subot',
                'external_program_id' => 10,
                'external_level_id' => 2,
                'id_jenis' => $jenisId,
                'aktif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Mapping level duplikat harus ditolak.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        DB::table('subot_program_certificate_mappings')->insert([
            'source_system' => 'management_subot',
            'external_program_id' => 30,
            'external_level_id' => 0,
            'id_jenis' => $jenisId,
            'aktif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertSame(
            'L:0',
            DB::table('subot_program_certificate_mappings')
                ->where('external_level_id', 0)
                ->value('mapping_level_key')
        );
    }

    public function test_one_student_can_have_multiple_enrollments_and_cancelled_is_preserved(): void
    {
        $pesertaId = DB::table('peserta')->insertGetId([
            'nama' => 'Peserta Test',
        ]);

        DB::table('subot_enrollments')->insert([
            [
                'source_system' => 'management_subot',
                'id_peserta' => $pesertaId,
                'student_external_id' => '11111111-1111-4111-8111-111111111111',
                'enrollment_type' => 'individu',
                'external_enrollment_id' => 15,
                'source_reference_id' => 42,
                'external_program_id' => 7,
                'external_level_id' => 2,
                'external_class_id' => 3,
                'status_sumber' => 'aktif',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_berakhir' => '2026-12-31',
                'relation_valid' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'source_system' => 'management_subot',
                'id_peserta' => $pesertaId,
                'student_external_id' => '11111111-1111-4111-8111-111111111111',
                'enrollment_type' => 'ekskul',
                'external_enrollment_id' => 15,
                'source_reference_id' => 99,
                'external_program_id' => 8,
                'external_level_id' => 4,
                'external_class_id' => null,
                'status_sumber' => 'dibatalkan',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_berakhir' => '2026-12-31',
                'relation_valid' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->assertDatabaseCount('subot_enrollments', 2);
        $this->assertSame('dibatalkan', DB::table('subot_enrollments')
            ->where('enrollment_type', 'ekskul')
            ->value('status_sumber'));
    }

    public function test_enrollment_restricts_participant_delete_and_catalog_delete_is_non_destructive(): void
    {
        $pesertaId = DB::table('peserta')->insertGetId(['nama' => 'Restrict Test']);
        DB::table('subot_enrollments')->insert([
            'source_system' => 'management_subot',
            'id_peserta' => $pesertaId,
            'student_external_id' => '22222222-2222-4222-8222-222222222222',
            'enrollment_type' => 'individu',
            'external_enrollment_id' => 20,
            'source_reference_id' => 50,
            'external_program_id' => 9,
            'status_sumber' => 'aktif',
            'relation_valid' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            DB::table('peserta')->where('id_peserta', $pesertaId)->delete();
            $this->fail('Peserta tidak boleh dihapus bila masih direferensikan enrollment.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        DB::table('subot_classes')->insert([
            'source_system' => 'management_subot',
            'external_class_id' => 31,
            'name' => 'Kelas Histori',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('subot_classes')->where('external_class_id', 31)->delete();
        $this->assertDatabaseHas('subot_enrollments', [
            'external_enrollment_id' => 20,
        ]);
    }

    public function test_sync_run_review_and_model_casts_work(): void
    {
        $runId = DB::table('subot_sync_runs')->insertGetId([
            'run_uuid' => '33333333-3333-4333-8333-333333333333',
            'source_system' => 'management_subot',
            'stream' => 'students',
            'mode' => 'incremental',
            'status' => 'completed',
            'pages_processed' => 2,
            'records_received' => 3,
            'records_upserted' => 2,
            'records_flagged' => 1,
            'started_at' => now(),
            'finished_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $review = SubotReviewItem::query()->create([
            'source_system' => 'management_subot',
            'sync_run_id' => $runId,
            'stream' => 'students',
            'issue_code' => 'NAME_EXCEEDS_TARGET_LENGTH',
            'severity' => 'warning',
            'entity_type' => 'student',
            'metadata_json' => ['actual_length' => 180, 'max_allowed_length' => 150],
            'status' => 'open',
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'occurrence_count' => 1,
        ]);

        $this->assertIsArray($review->metadata_json);
        $this->assertSame(180, $review->metadata_json['actual_length']);

        $run = SubotSyncRun::query()->findOrFail($runId);
        $this->assertSame(2, $run->pages_processed);

        $mapping = SubotProgramCertificateMapping::query()->create([
            'source_system' => 'management_subot',
            'external_program_id' => 44,
            'external_level_id' => null,
            'id_jenis' => DB::table('jenis_sertifikat')->insertGetId([
                'kode' => 'TEST',
                'nama_jenis' => 'Tes',
                'aktif' => true,
            ]),
            'aktif' => true,
        ]);
        $this->assertTrue($mapping->aktif);

        $participantId = DB::table('peserta')->insertGetId(['nama' => 'Model Peserta']);
        $enrollment = SubotEnrollment::query()->create([
            'source_system' => 'management_subot',
            'id_peserta' => $participantId,
            'student_external_id' => '44444444-4444-4444-8444-444444444444',
            'enrollment_type' => 'individu',
            'external_enrollment_id' => 55,
            'source_reference_id' => 66,
            'external_program_id' => 44,
            'status_sumber' => 'aktif',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_berakhir' => '2026-12-31',
            'relation_valid' => true,
        ]);
        $this->assertTrue($enrollment->relation_valid);
        $this->assertSame('2026-01-01', $enrollment->tanggal_mulai->toDateString());
    }
}
