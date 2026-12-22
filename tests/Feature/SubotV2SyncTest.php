<?php

namespace Tests\Feature;

use App\Models\SubotEnrollment;
use App\Models\SubotSyncCheckpoint;
use App\Services\SubotV2ApiClient;
use App\Services\SubotV2SyncEngine;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class SubotV2SyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-static-token',
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
            'services.subot.v2_sync_enabled' => false,
        ]);
        DB::purge('sqlite');
        $this->createMirrorSchema();
    }

    public function test_feature_flag_defaults_off_and_apply_is_rejected_by_command(): void
    {
        $this->assertFalse((bool) config('services.subot.v2_sync_enabled', false));

        $this->artisan('subot:v2-sync', ['--apply' => true])
            ->expectsOutputToContain('SUBOT_V2_SYNC_ENABLED tidak aktif')
            ->assertExitCode(1);
    }

    public function test_dry_run_fetches_pages_without_writes(): void
    {
        Http::fake([
            'https://subot.test/api/v2/certificate/catalog/programs*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'program_id_numeric ASC'],
                ],
                'data' => [[
                    'program_id' => '10',
                    'name' => 'Robotik',
                    'created_at' => '2026-12-22T01:00:00Z',
                    'updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 1,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $engine = app(SubotV2SyncEngine::class);
        $summary = $engine->sync(['catalog/programs'], false);

        $this->assertSame(1, $summary['catalog/programs']['received']);
        $this->assertSame(0, $summary['catalog/programs']['upserted']);
        $this->assertDatabaseCount('subot_programs', 0);
        $this->assertDatabaseCount('subot_sync_runs', 0);
    }

    public function test_catalog_apply_upsert_is_idempotent(): void
    {
        config(['services.subot.v2_sync_enabled' => true]);

        Http::fake([
            'https://subot.test/api/v2/certificate/catalog/programs*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'program_id_numeric ASC'],
                ],
                'data' => [[
                    'program_id' => '10',
                    'name' => 'Robotik',
                    'created_at' => '2026-12-22T01:00:00Z',
                    'updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 1,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $engine = app(SubotV2SyncEngine::class);
        $first = $engine->sync(['catalog/programs'], true);
        $second = $engine->sync(['catalog/programs'], true);

        $this->assertSame(1, $first['catalog/programs']['upserted']);
        $this->assertDatabaseCount('subot_programs', 1);
        $this->assertSame(2, DB::table('subot_sync_runs')->count());
    }

    public function test_offset_timestamp_request_is_rejected_by_validator(): void
    {
        $this->expectException(RuntimeException::class);

        app(SubotV2ApiClient::class)->fetchPage(
            'students',
            100,
            null,
            '2026-12-22T10:00:00+07:00',
            null
        );
    }

    public function test_cursor_repeated_is_rejected(): void
    {
        Http::fake([
            'https://subot.test/api/v2/certificate/catalog/classes*' => Http::sequence()
                ->push([
                    'success' => true,
                    'meta' => [
                        'api_version' => '2.1',
                        'source_system' => 'management_subot',
                        'source_timezone' => 'Asia/Jakarta',
                        'server_time' => '2026-12-22T03:00:00Z',
                        'sync_window' => [
                            'updated_since' => null,
                            'updated_until' => '2026-12-22T02:59:50Z',
                        ],
                        'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'class_id_numeric ASC'],
                    ],
                    'data' => [],
                    'pagination' => [
                        'per_page' => 100,
                        'returned_count' => 0,
                        'next_cursor' => 'same-cursor',
                        'has_more_pages' => true,
                    ],
                ])
                ->push([
                    'success' => true,
                    'meta' => [
                        'api_version' => '2.1',
                        'source_system' => 'management_subot',
                        'source_timezone' => 'Asia/Jakarta',
                        'server_time' => '2026-12-22T03:00:00Z',
                        'sync_window' => [
                            'updated_since' => null,
                            'updated_until' => '2026-12-22T02:59:50Z',
                        ],
                        'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'class_id_numeric ASC'],
                    ],
                    'data' => [],
                    'pagination' => [
                        'per_page' => 100,
                        'returned_count' => 0,
                        'next_cursor' => 'same-cursor',
                        'has_more_pages' => true,
                    ],
                ]),
        ]);

        $this->expectException(RuntimeException::class);
        app(SubotV2SyncEngine::class)->sync(['catalog/classes'], false);
    }

    public function test_student_uuid_invalid_is_reviewed_not_upserted(): void
    {
        config(['services.subot.v2_sync_enabled' => true]);

        Http::fake([
            'https://subot.test/api/v2/certificate/students*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'source_pk_numeric ASC'],
                ],
                'data' => [[
                    'student_id' => 'not-a-uuid',
                    'source_pk' => '1',
                    'nis' => '0001',
                    'nama_lengkap' => 'Siswa',
                    'tl' => 'Bandung',
                    'tanggal_lahir' => '2012-01-01',
                    'status_siswa' => 'aktif',
                    'status_siswa_raw' => 'Aktif',
                    'has_enrollment' => true,
                    'created_at' => '2026-12-22T01:00:00Z',
                    'updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 1,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $summary = app(SubotV2SyncEngine::class)->sync(['students'], true);
        $this->assertSame(1, $summary['students']['flagged']);
        $this->assertDatabaseCount('peserta', 0);
    }

    public function test_enrollment_without_student_is_reviewed(): void
    {
        config(['services.subot.v2_sync_enabled' => true]);

        Http::fake([
            'https://subot.test/api/v2/certificate/enrollments*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'enrollment_type ASC', 'enrollment_id_numeric ASC'],
                ],
                'data' => [[
                    'enrollment_id' => '15',
                    'enrollment_type' => 'individu',
                    'source_reference_id' => '42',
                    'student_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'program_id' => '10',
                    'level_id' => null,
                    'class_id' => null,
                    'status' => 'aktif',
                    'tanggal_mulai' => '2026-01-01',
                    'tanggal_berakhir' => '2026-12-31',
                    'enrollment_updated_at' => '2026-12-22T02:00:00Z',
                    'membership_updated_at' => null,
                    'subscription_updated_at' => null,
                    'effective_updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 1,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        $summary = app(SubotV2SyncEngine::class)->sync(['enrollments'], true);

        $this->assertSame(1, $summary['enrollments']['flagged']);
        $this->assertDatabaseCount('subot_enrollments', 0);
    }

    public function test_http_401_o_auth_token_is_refreshed_once(): void
    {
        config([
            'services.subot.api_oauth.token_url' => 'https://subot.test/oauth/token',
            'services.subot.api_oauth.client_id' => 'test-client',
            'services.subot.api_oauth.client_secret' => 'test-secret',
            'services.subot.api_oauth.scope' => 'certificate:students:read certificate:catalog:read',
        ]);

        Http::fakeSequence('https://subot.test/oauth/token')
            ->push(['access_token' => 'first-token', 'expires_in' => 3600], 200)
            ->push(['access_token' => 'second-token', 'expires_in' => 3600], 200);

        Http::fakeSequence('https://subot.test/api/v2/certificate/catalog/classes*')
            ->push([], 401)
            ->push([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'class_id_numeric ASC'],
                ],
                'data' => [],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 0,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ], 200);

        $body = app(SubotV2ApiClient::class)->fetchPage('catalog/classes', 100, null, null, null);
        $this->assertTrue($body['success']);
    }

    public function test_http_429_honors_retry_and_succeeds(): void
    {
        Http::fakeSequence('https://subot.test/api/v2/certificate/catalog/classes*')
            ->push([], 429)
            ->push([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'class_id_numeric ASC'],
                ],
                'data' => [],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 0,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ], 200);

        $body = app(SubotV2ApiClient::class)->fetchPage('catalog/classes', 100, null, null, null);
        $this->assertTrue($body['success']);
    }

    public function test_invalid_json_response_is_rejected(): void
    {
        Http::fake([
            'https://subot.test/api/v2/certificate/catalog/classes*' => Http::response('not-json', 200),
        ]);

        $this->expectException(RuntimeException::class);
        app(SubotV2ApiClient::class)->fetchPage('catalog/classes', 100, null, null, null);
    }

    public function test_student_name_overflow_is_reviewed_without_truncate(): void
    {
        config(['services.subot.v2_sync_enabled' => true]);

        Http::fake([
            'https://subot.test/api/v2/certificate/students*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => ['updated_since' => null, 'updated_until' => '2026-12-22T02:59:50Z'],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'source_pk_numeric ASC'],
                ],
                'data' => [[
                    'student_id' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'source_pk' => '1',
                    'nis' => '0001',
                    'nama_lengkap' => str_repeat('A', 151),
                    'tl' => 'Bandung',
                    'tanggal_lahir' => '2012-01-01',
                    'status_siswa' => 'aktif',
                    'status_siswa_raw' => 'Aktif',
                    'has_enrollment' => true,
                    'created_at' => '2026-12-22T01:00:00Z',
                    'updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => ['per_page' => 100, 'returned_count' => 1, 'next_cursor' => null, 'has_more_pages' => false],
            ]),
        ]);

        $summary = app(SubotV2SyncEngine::class)->sync(['students'], true);
        $this->assertSame(1, $summary['students']['flagged']);
        $this->assertDatabaseCount('peserta', 0);
    }

    public function test_checkpoint_does_not_advance_when_page_write_fails(): void
    {
        config(['services.subot.v2_sync_enabled' => true]);

        DB::table('subot_sync_checkpoints')->insert([
            'source_system' => 'management_subot',
            'stream' => 'catalog/programs',
            'last_committed_watermark' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Http::fake([
            'https://subot.test/api/v2/certificate/catalog/programs*' => Http::response([
                'success' => true,
                'meta' => [
                    'api_version' => '2.1',
                    'source_system' => 'management_subot',
                    'source_timezone' => 'Asia/Jakarta',
                    'server_time' => '2026-12-22T03:00:00Z',
                    'sync_window' => [
                        'updated_since' => null,
                        'updated_until' => '2026-12-22T02:59:50Z',
                    ],
                    'ordering' => ['is_null_ts ASC', 'sort_ts ASC', 'program_id_numeric ASC'],
                ],
                'data' => [[
                    'program_id' => 'invalid',
                    'name' => 'Robotik',
                    'updated_at' => '2026-12-22T02:00:00Z',
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'returned_count' => 1,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ]),
        ]);

        try {
            app(SubotV2SyncEngine::class)->sync(['catalog/programs'], true);
            $this->fail('Invalid catalog record should fail.');
        } catch (RuntimeException) {
            $this->assertTrue(true);
        }

        $this->assertNull(SubotSyncCheckpoint::query()
            ->where('stream', 'catalog/programs')
            ->value('last_committed_watermark'));
    }

    private function createMirrorSchema(): void
    {
        Schema::create('peserta', function (Blueprint $table) {
            $table->increments('id_peserta');
            $table->uuid('id_eksternal')->nullable()->unique();
            $table->string('nis', 32)->nullable()->unique();
            $table->string('sumber', 20)->default('manual');
            $table->string('status_sumber', 50)->nullable();
            $table->boolean('terdaftar_kursus')->default(false);
            $table->timestamp('disinkronkan_pada')->nullable();
            $table->timestamp('sumber_diubah_pada')->nullable();
            $table->string('nama', 150);
            $table->string('tempat_lahir', 100)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->dateTime('dibuat_pada')->nullable();
            $table->dateTime('diubah_pada')->nullable();
        });

        $tables = [
            'subot_programs',
            'subot_levels',
            'subot_classes',
        ];
        foreach ($tables as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->string('source_system', 64)->default('management_subot');
                $table->unsignedBigInteger($tableName === 'subot_programs'
                    ? 'external_program_id'
                    : ($tableName === 'subot_levels' ? 'external_level_id' : 'external_class_id'));
                if ($tableName === 'subot_levels') {
                    $table->unsignedBigInteger('external_program_id');
                }
                $table->string('name', 255);
                $table->timestamp('sumber_diubah_pada')->nullable();
                $table->timestamp('disinkronkan_pada')->nullable();
                $table->timestamps();
            });
        }

        Schema::create('subot_enrollments', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64)->default('management_subot');
            $table->unsignedInteger('id_peserta')->nullable();
            $table->char('student_external_id', 36);
            $table->string('enrollment_type', 20);
            $table->unsignedBigInteger('external_enrollment_id');
            $table->unsignedBigInteger('source_reference_id');
            $table->unsignedBigInteger('external_program_id');
            $table->unsignedBigInteger('external_level_id')->nullable();
            $table->unsignedBigInteger('external_class_id')->nullable();
            $table->string('status_sumber', 50);
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_berakhir')->nullable();
            $table->timestamp('enrollment_updated_at')->nullable();
            $table->timestamp('membership_updated_at')->nullable();
            $table->timestamp('subscription_updated_at')->nullable();
            $table->timestamp('sumber_diubah_pada')->nullable();
            $table->boolean('relation_valid')->default(true);
            $table->char('content_hash', 64)->nullable();
            $table->timestamp('disinkronkan_pada')->nullable();
            $table->timestamps();
        });

        Schema::create('subot_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->char('run_uuid', 36);
            $table->string('source_system', 64);
            $table->string('stream', 64);
            $table->string('mode', 20);
            $table->string('status', 20);
            $table->timestamp('window_start')->nullable();
            $table->timestamp('window_end')->nullable();
            $table->unsignedInteger('pages_processed')->default(0);
            $table->unsignedInteger('records_received')->default(0);
            $table->unsignedInteger('records_upserted')->default(0);
            $table->unsignedInteger('records_flagged')->default(0);
            $table->timestamp('started_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestamps();
        });

        Schema::create('subot_sync_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64);
            $table->string('stream', 64);
            $table->timestamp('last_committed_watermark')->nullable();
            $table->char('active_run_uuid', 36)->nullable();
            $table->text('active_cursor')->nullable();
            $table->timestamp('active_window_end')->nullable();
            $table->timestamp('last_full_reconcile_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subot_review_items', function (Blueprint $table) {
            $table->id();
            $table->string('source_system', 64);
            $table->unsignedBigInteger('sync_run_id')->nullable();
            $table->string('stream', 64);
            $table->string('issue_code', 80);
            $table->string('severity', 20);
            $table->string('entity_type', 30);
            $table->string('external_entity_id', 255)->nullable();
            $table->string('conflicting_external_id', 255)->nullable();
            $table->string('field_name', 100)->nullable();
            $table->unsignedInteger('actual_length')->nullable();
            $table->unsignedInteger('max_allowed_length')->nullable();
            $table->char('value_sha256', 64)->nullable();
            $table->json('metadata_json')->nullable();
            $table->string('status', 30)->default('open');
            $table->text('resolution_note')->nullable();
            $table->unsignedInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->unsignedInteger('occurrence_count')->default(1);
            $table->timestamps();
        });
    }
}
