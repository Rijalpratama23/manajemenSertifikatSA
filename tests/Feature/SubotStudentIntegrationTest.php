<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\JenisSertifikat;
use App\Models\Peserta;
use App\Models\TemplateSertifikat;
use App\Services\SubotStudentApiClient;
use App\Services\SubotStudentIntegrationService;
use App\Services\SubotTrainerDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

class SubotStudentIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private string $secret = 'test-subot-webhook-secret';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'services.subot.webhook_secret' => $this->secret,
            'services.subot.webhook_timestamp_tolerance' => 300,
        ]);

        JenisSertifikat::query()->create([
            'kode' => 'KURSUS',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
    }

    public function test_registered_webhook_creates_course_participant_and_duplicate_event_is_idempotent(): void
    {
        $payload = $this->registeredPayload();
        $firstResponse = $this->sendWebhook($payload);

        $firstResponse
            ->assertAccepted()
            ->assertJsonPath('received', true)
            ->assertJsonPath('duplicate', false);

        $participant = Peserta::query()->where('id_eksternal', $payload['data']['student_id'])->firstOrFail();
        $this->assertSame('000012345678', $participant->nis);
        $this->assertSame('Siswa Kursus', $participant->nama);
        $this->assertSame('Bandung', $participant->tempat_lahir);
        $this->assertTrue($participant->terdaftar_kursus);
        $this->assertDatabaseHas('peserta_jenis_sertifikat', [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => JenisSertifikat::query()->where('kode', 'KURSUS')->value('id_jenis'),
        ]);

        $this->sendWebhook($payload)
            ->assertAccepted()
            ->assertJsonPath('duplicate', true);

        $this->assertDatabaseCount('peserta', 1);
        $this->assertDatabaseCount('subot_webhook_events', 1);
    }

    public function test_course_participant_page_refreshes_subot_data_for_saved_students(): void
    {
        $olderParticipant = Peserta::query()->create([
            'nama' => 'Peserta Lama',
            'email' => 'lama@example.test',
            'nis' => '000012349998',
            'terdaftar_kursus' => true,
        ]);
        $olderParticipant->forceFill(['dibuat_pada' => now()->subDays(2)])->save();
        $studentId = '8a3512cb-3592-4c48-bc36-0da480945cca';
        $matchingParticipant = Peserta::query()->create([
            'id_eksternal' => $studentId,
            'sumber' => 'subot',
            'nama' => 'Nama Lama Sebelum Sinkronisasi',
            'nis' => null,
            'terdaftar_kursus' => true,
        ]);
        $matchingParticipant->forceFill(['dibuat_pada' => now()->subDay()])->save();
        $this->fakeStudentApiSync('Siswa Subot Baru', $studentId);

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-refresh-list-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->where('kode', 'KURSUS')->firstOrFail();

        $coursePage = $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $courseType->id_jenis]))
            ->assertOk();
        $coursePage->assertViewHas('participants', function ($participants) use ($studentId): bool {
            return $participants->contains(
                fn (Peserta $participant) => $participant->id_eksternal === $studentId
                    && $participant->nama === 'Siswa Subot Baru'
                    && $participant->nis === '000012349999',
            );
        });

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $courseType->id_jenis]))
            ->assertOk();

        $this->assertDatabaseHas('peserta', [
            'id_eksternal' => $studentId,
            'nama' => 'Siswa Subot Baru',
            'nis' => '000012349999',
            'terdaftar_kursus' => true,
        ]);
        $this->assertDatabaseCount('peserta', 2);
    }

    public function test_course_participant_page_syncs_students_without_nis_as_null(): void
    {
        $studentId = 'ebda4270-b590-456d-bf36-11fb59556dcb';
        Peserta::query()->create([
            'id_eksternal' => $studentId,
            'sumber' => 'subot',
            'nama' => 'Siswa Subot Tanpa NIS Lama',
            'nis' => null,
            'terdaftar_kursus' => true,
        ]);
        $this->fakeStudentApiSync('Siswa Subot Tanpa NIS', $studentId, '');

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-empty-nis-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->where('kode', 'KURSUS')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $courseType->id_jenis]))
            ->assertOk()
            ->assertViewHas('participants', function ($participants): bool {
                return $participants->first()->id_eksternal === 'ebda4270-b590-456d-bf36-11fb59556dcb'
                    && $participants->first()->nis === null;
            });

        $this->assertDatabaseHas('peserta', [
            'id_eksternal' => $studentId,
            'nama' => 'Siswa Subot Tanpa NIS',
            'nis' => null,
        ]);
        $this->assertDatabaseCount('peserta', 1);
    }

    public function test_student_with_nis_linked_to_another_subot_id_is_imported_without_overwriting_existing_mapping(): void
    {
        $existingParticipant = Peserta::query()->create([
            'id_eksternal' => 'bc69ed91-2f4d-4c90-9a7b-8a66c89cf50d',
            'sumber' => 'subot',
            'nis' => '000012340001',
            'nama' => 'Peserta Sudah Terhubung',
            'email' => 'terhubung@example.test',
            'terdaftar_kursus' => true,
        ]);
        $student = [
            'student_id' => '3c8b07f4-4d99-485e-a889-9f4f262bb467',
            'nis' => '000012340001',
            'nama_lengkap' => 'Peserta ID Subot Berbeda',
            'tl' => null,
            'tanggal_lahir' => null,
            'status_siswa' => 'aktif',
            'updated_at' => now()->toIso8601String(),
            'courses' => [[
                'type' => 'individu',
                'status' => 'aktif',
            ]],
        ];
        $integration = app(SubotStudentIntegrationService::class);

        $integration->syncStudent($student);
        $integration->syncStudent($student);

        $newParticipant = Peserta::query()
            ->where('id_eksternal', $student['student_id'])
            ->firstOrFail();

        $this->assertNull($newParticipant->nis);
        $this->assertSame('Peserta Sudah Terhubung', $existingParticipant->fresh()->nama);
        $this->assertSame($existingParticipant->id_eksternal, $existingParticipant->fresh()->id_eksternal);
        $this->assertDatabaseCount('peserta', 2);
    }

    public function test_certificate_issuance_page_uses_saved_participants_without_syncing_subot_on_request(): void
    {
        $participant = Peserta::query()->create([
            'id_eksternal' => 'ae7097cd-12ab-4b54-a877-86fa47759132',
            'sumber' => 'subot',
            'nama' => 'Peserta Tersimpan',
            'email' => 'tersimpan@example.test',
            'terdaftar_kursus' => true,
        ]);
        $this->fakeStudentApiSync('Siswa Subot Baru', 'f2955ad0-ed60-4a2d-b1ab-7e6740c5925f');

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-refresh-issuance-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->create([
            'kode' => '34',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);
        TemplateSertifikat::query()->create([
            'id_jenis' => $courseType->id_jenis,
            'nama_template' => 'Template Kursus',
            'berkas_desain' => 'certificate-templates/course.png',
            'aktif' => true,
        ]);
        $this->mock(SubotTrainerDirectory::class, function (MockInterface $mock): void {
            $mock->shouldReceive('availableTrainers')->once()->andReturn(collect());
        });

        $this->actingAs($admin)
            ->get(route('certificate-issues.create'))
            ->assertOk()
            ->assertViewHas('peserta', function ($participants) use ($participant): bool {
                return $participants->contains(
                    fn (Peserta $candidate) => $candidate->is($participant),
                );
            });

        Http::assertNothingSent();
        $this->assertDatabaseMissing('peserta', [
            'id_eksternal' => 'f2955ad0-ed60-4a2d-b1ab-7e6740c5925f',
        ]);
    }

    public function test_course_participant_page_syncs_an_updated_nis_for_an_existing_subot_student(): void
    {
        $studentId = '51e37b0e-d4e1-49a5-82a8-574c11b7753f';
        Peserta::query()->create([
            'id_eksternal' => $studentId,
            'sumber' => 'subot',
            'nama' => 'Dadan Testing New',
            'terdaftar_kursus' => true,
        ]);
        $this->fakeStudentApiSync('Dadan Testing New', $studentId, '20230040150');
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-nis-refresh-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->where('kode', 'KURSUS')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $courseType->id_jenis]))
            ->assertOk()
            ->assertSee('20230040150');
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($studentId): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['student_ids'][0] ?? null) === $studentId;
        });

        $this->assertDatabaseHas('peserta', [
            'id_eksternal' => $studentId,
            'nis' => 20230040150,
        ]);
        $this->assertSame(
            1,
            Peserta::query()->where('id_eksternal', $studentId)->count(),
        );
    }

    public function test_partial_course_participant_refresh_syncs_visible_subot_students(): void
    {
        $studentId = '4ec44c88-0556-455d-b646-c39054b60c9a';
        Peserta::query()->create([
            'id_eksternal' => $studentId,
            'sumber' => 'subot',
            'nama' => 'Dadan Testing New',
            'terdaftar_kursus' => true,
        ]);
        $this->fakeStudentApiSync('Dadan Testing New', $studentId, '20230040122');
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-partial-nis-refresh-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->where('kode', 'KURSUS')->firstOrFail();

        $response = $this->actingAs($admin)
            ->getJson(route('participants.index', [
                'jenis' => $courseType->id_jenis,
                'partial' => 1,
            ]))
            ->assertOk();
        $this->assertStringContainsString('20230040122', $response->json('table'));
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use ($studentId): bool {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['student_ids'][0] ?? null) === $studentId;
        });

        $this->assertDatabaseHas('peserta', [
            'id_eksternal' => $studentId,
            'nis' => 20230040122,
        ]);
    }

    public function test_webhook_rejects_an_invalid_signature(): void
    {
        $payload = $this->registeredPayload();
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        $this->call('POST', '/api/integrations/subot/students', [], [], [], [
            'HTTP_X_SUBOT_TIMESTAMP' => (string) now()->timestamp,
            'HTTP_X_SUBOT_SIGNATURE' => 'sha256='.str_repeat('0', 64),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body)->assertUnauthorized();

        $this->assertDatabaseCount('peserta', 0);
    }

    public function test_registered_participant_without_nis_appears_in_course_list(): void
    {
        $payload = $this->registeredPayload();
        $payload['data']['nis'] = null;
        $this->sendWebhook($payload)->assertAccepted();

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-integration-test',
            'password_hash' => 'password',
        ]);
        $courseType = JenisSertifikat::query()->where('kode', 'KURSUS')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('participants.index', ['jenis' => $courseType->id_jenis]))
            ->assertOk()
            ->assertSee('Siswa Kursus')
            ->assertViewHas('participants', fn ($participants) => $participants->total() === 1);
    }

    public function test_subot_managed_participant_cannot_be_manually_changed_or_deleted(): void
    {
        $payload = $this->registeredPayload();
        $this->sendWebhook($payload)->assertAccepted();

        $participant = Peserta::query()->where('id_eksternal', $payload['data']['student_id'])->firstOrFail();
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-managed-test',
            'password_hash' => 'password',
        ]);

        $this->actingAs($admin)
            ->put(route('participants.update', $participant), [
                'nama' => 'Nama Manual',
                'nis' => '12345',
            ])
            ->assertRedirect(route('participants.index'))
            ->assertSessionHas('error');

        $this->delete(route('participants.destroy', $participant))
            ->assertRedirect(route('participants.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('peserta', [
            'id_peserta' => $participant->id_peserta,
            'nama' => 'Siswa Kursus',
        ]);
    }

    public function test_deleted_webhook_keeps_participant_history_but_removes_course_eligibility(): void
    {
        $registered = $this->registeredPayload();
        $this->sendWebhook($registered)->assertAccepted();

        $deleted = [
            'event_id' => (string) Str::uuid(),
            'event' => 'student.deleted',
            'occurred_at' => now()->addSecond()->toIso8601String(),
            'data' => ['student_id' => $registered['data']['student_id']],
        ];
        $this->sendWebhook($deleted)->assertAccepted();

        $participant = Peserta::query()->where('id_eksternal', $registered['data']['student_id'])->firstOrFail();
        $this->assertFalse($participant->terdaftar_kursus);
        $this->assertSame('deleted', $participant->status_sumber);
        $this->assertDatabaseMissing('peserta_jenis_sertifikat', [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => JenisSertifikat::query()->where('kode', 'KURSUS')->value('id_jenis'),
        ]);
    }

    public function test_api_sync_preserves_leading_zero_nis_and_excludes_cancelled_only_enrollments(): void
    {
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-api-token',
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
        ]);

        Http::fakeSequence('https://subot.test/api/v1/certificate/students*')
            ->push([
                'success' => true,
                'data' => [[
                    'student_id' => 'd75e303b-a78e-4e8d-88ca-32615c2bd9d1',
                    'nis' => '000012345678',
                    'nama_lengkap' => 'Siswa Contoh',
                    'tl' => 'Bandung',
                    'tanggal_lahir' => '2012-04-15',
                    'status_siswa' => 'aktif',
                    'updated_at' => '2026-12-04T12:00:00+07:00',
                    'courses' => [[
                        'enrollment_id' => 'enroll-1',
                        'type' => 'individu',
                        'id' => '42',
                        'status' => 'dibatalkan',
                    ]],
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => 'next-page',
                    'has_more_pages' => true,
                ],
            ], 200)
            ->push([
                'success' => true,
                'data' => [[
                    'student_id' => '29d73b6c-8533-4f4e-9dc0-b7f6542e7391',
                    'nis' => null,
                    'nama_lengkap' => 'Siswa Ekskul',
                    'tl' => 'Sukabumi',
                    'tanggal_lahir' => null,
                    'status_siswa' => 'aktif',
                    'updated_at' => '2026-12-04T12:01:00+07:00',
                    'courses' => [[
                        'enrollment_id' => 'enroll-2',
                        'type' => 'ekskul',
                        'id' => '43',
                        'status' => 'selesai',
                    ]],
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ], 200);

        $count = app(SubotStudentApiClient::class)->syncAll(app(SubotStudentIntegrationService::class));

        $participant = Peserta::query()->where('id_eksternal', 'd75e303b-a78e-4e8d-88ca-32615c2bd9d1')->firstOrFail();
        $finishedCourseParticipant = Peserta::query()->where('id_eksternal', '29d73b6c-8533-4f4e-9dc0-b7f6542e7391')->firstOrFail();
        $this->assertSame(2, $count);
        $this->assertSame('000012345678', $participant->nis);
        $this->assertFalse($participant->terdaftar_kursus);
        $this->assertTrue($finishedCourseParticipant->terdaftar_kursus);
        $this->assertNull($finishedCourseParticipant->nis);
        $this->assertDatabaseMissing('peserta_jenis_sertifikat', [
            'id_peserta' => $participant->id_peserta,
            'id_jenis' => JenisSertifikat::query()->where('kode', 'KURSUS')->value('id_jenis'),
        ]);

        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-subot-api-sync-test',
            'password_hash' => 'password',
        ]);
        $this->actingAs($admin)
            ->get(route('participants.index', [
                'jenis' => JenisSertifikat::query()->where('kode', 'KURSUS')->value('id_jenis'),
            ]))
            ->assertOk()
            ->assertDontSee('Siswa Contoh')
            ->assertSee('Siswa Ekskul');
    }

    public function test_out_of_order_student_update_does_not_overwrite_newer_source_data(): void
    {
        $registered = $this->registeredPayload();
        $this->sendWebhook($registered)->assertAccepted();

        $staleUpdate = [
            'event_id' => (string) Str::uuid(),
            'event' => 'student.updated',
            'occurred_at' => now()->subMinute()->toIso8601String(),
            'data' => [
                'student_id' => $registered['data']['student_id'],
                'nama_lengkap' => 'Nama Lama',
            ],
        ];
        $this->sendWebhook($staleUpdate)->assertAccepted();

        $this->assertSame(
            'Siswa Kursus',
            Peserta::query()->where('id_eksternal', $registered['data']['student_id'])->value('nama'),
        );
    }

    private function sendWebhook(array $payload)
    {
        $timestamp = (string) now()->timestamp;
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);

        return $this->call('POST', '/api/integrations/subot/students', [], [], [], [
            'HTTP_X_SUBOT_TIMESTAMP' => $timestamp,
            'HTTP_X_SUBOT_SIGNATURE' => $signature,
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $body);
    }

    private function registeredPayload(): array
    {
        return [
            'event_id' => (string) Str::uuid(),
            'event' => 'student.registered',
            'occurred_at' => now()->toIso8601String(),
            'data' => [
                'student_id' => (string) Str::uuid(),
                'nis' => '000012345678',
                'nama_lengkap' => 'Siswa Kursus',
                'tl' => 'Bandung',
                'tanggal_lahir' => '2012-04-15',
                'status_siswa' => 'aktif',
                'course' => [
                    'type' => 'ekskul',
                    'id' => '42',
                ],
            ],
        ];
    }

    private function fakeStudentApiSync(string $name, string $studentId, ?string $nis = '000012349999'): void
    {
        config([
            'services.subot.base_url' => 'https://subot.test',
            'services.subot.api_token' => 'test-api-token',
            'services.subot.api_oauth.token_url' => '',
            'services.subot.api_oauth.client_id' => '',
            'services.subot.api_oauth.client_secret' => '',
        ]);

        Http::fake([
            'https://subot.test/api/v1/certificate/students*' => Http::response([
                'success' => true,
                'data' => [[
                    'student_id' => $studentId,
                    'nis' => $nis,
                    'nama_lengkap' => $name,
                    'tl' => 'Sukabumi',
                    'tanggal_lahir' => '2012-04-15',
                    'status_siswa' => 'aktif',
                    'updated_at' => now()->toIso8601String(),
                    'courses' => [[
                        'enrollment_id' => 'enrollment-new',
                        'type' => 'individu',
                        'id' => '42',
                        'status' => 'aktif',
                    ]],
                ]],
                'pagination' => [
                    'per_page' => 100,
                    'next_cursor' => null,
                    'has_more_pages' => false,
                ],
            ], 200),
        ]);
    }
}
