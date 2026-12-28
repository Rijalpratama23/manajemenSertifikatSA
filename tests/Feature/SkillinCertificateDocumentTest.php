<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Peserta;
use App\Models\SkillinCertificate;
use App\Models\SkillinProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SkillinCertificateDocumentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_view_and_download_a_pdf_from_the_lms_without_exposing_the_api_token(): void
    {
        $participant = $this->createParticipant(55, 'Peserta Bersertifikat');
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
        ]);
        $certificate = $this->createCertificate($participant, $program, 801);
        $admin = $this->createAdmin();
        $this->configureLmsClient();

        Http::fake(fn () => Http::response('%PDF-1.7 LMS certificate', 200, [
            'Content-Type' => 'application/pdf',
        ]));

        $preview = $this->actingAs($admin)
            ->get(route('participants.skillin-certificates.view', [
                'peserta' => $participant,
                'certificate' => $certificate,
            ]));
        $preview
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename="Sertifikat-Peserta-Bersertifikat-Pelatihan-Pertama.pdf"');
        $this->assertSame('%PDF-1.7 LMS certificate', $preview->getContent());

        $this->get(route('participants.skillin-certificates.download', [
            'peserta' => $participant,
            'certificate' => $certificate,
        ]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="Sertifikat-Peserta-Bersertifikat-Pelatihan-Pertama.pdf"');

        Http::assertSentCount(2);
        Http::assertSent(fn (ClientRequest $request) => (
            $request->header('Authorization') === ['Bearer test-skillin-api-token']
            && str_contains($request->url(), '/certificates/801/pdf?disposition=inline')
        ));
        Http::assertSent(fn (ClientRequest $request) => (
            $request->header('Authorization') === ['Bearer test-skillin-api-token']
            && str_contains($request->url(), '/certificates/801/pdf?disposition=attachment')
        ));
    }

    public function test_certificate_document_routes_cannot_access_another_participants_certificate(): void
    {
        $owner = $this->createParticipant(55, 'Pemilik Sertifikat');
        $otherParticipant = $this->createParticipant(56, 'Peserta Lain');
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
        ]);
        $certificate = $this->createCertificate($owner, $program, 801);
        $this->configureLmsClient();
        Http::fake();

        $this->actingAs($this->createAdmin())
            ->get(route('participants.skillin-certificates.view', [
                'peserta' => $otherParticipant,
                'certificate' => $certificate,
            ]))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_missing_historical_lms_pdf_returns_a_clear_unavailable_response(): void
    {
        $participant = $this->createParticipant(55, 'Peserta Bersertifikat');
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
        ]);
        $certificate = $this->createCertificate($participant, $program, 801);
        $this->configureLmsClient();
        Http::fake([
            'https://lms.example.test/api/v1/certificate-management/skillin/certificates/801/pdf*' => Http::response([
                'success' => false,
                'message' => 'Certificate PDF is not available.',
            ], 422),
        ]);

        $admin = $this->createAdmin();
        $this->actingAs($admin)
            ->get(route('participants.skillin-certificates.view', [
                'peserta' => $participant,
                'certificate' => $certificate,
            ]))
            ->assertStatus(422)
            ->assertSee('PDF sertifikat historis ini belum tersedia')
            ->assertSee('sertifikat tidak dibuat ulang dengan desain yang berbeda');

        $this->get(route('participants.skillin-certificates.download', [
            'peserta' => $participant,
            'certificate' => $certificate,
        ]))
            ->assertStatus(422)
            ->assertSee('PDF sertifikat historis ini belum tersedia')
            ->assertSee('sertifikat tidak dibuat ulang dengan desain yang berbeda');
    }

    public function test_lms_server_errors_remain_gateway_errors(): void
    {
        $participant = $this->createParticipant(55, 'Peserta Bersertifikat');
        $program = SkillinProgram::query()->create([
            'external_program_id' => 701,
            'name' => 'Pelatihan Pertama',
        ]);
        $certificate = $this->createCertificate($participant, $program, 801);
        $this->configureLmsClient();
        Http::fake([
            'https://lms.example.test/api/v1/certificate-management/skillin/certificates/801/pdf*' => Http::response([
                'success' => false,
            ], 500),
        ]);

        $this->actingAs($this->createAdmin())
            ->get(route('participants.skillin-certificates.view', [
                'peserta' => $participant,
                'certificate' => $certificate,
            ]))
            ->assertStatus(502)
            ->assertSee('Sertifikat Skillin belum dapat diakses dari LMS. Silakan coba lagi.');
    }

    private function createParticipant(int $lmsUserId, string $name): Peserta
    {
        return Peserta::query()->create([
            'lms_skillin_user_id' => $lmsUserId,
            'sumber' => 'skillin',
            'status_sumber' => 'certificate_issued',
            'nama' => $name,
            'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        ]);
    }

    private function createCertificate(Peserta $participant, SkillinProgram $program, int $externalId): SkillinCertificate
    {
        return SkillinCertificate::query()->create([
            'external_certificate_id' => $externalId,
            'id_peserta' => $participant->getKey(),
            'skillin_program_id' => $program->getKey(),
            'issued_at' => '2026-12-01',
        ]);
    }

    private function createAdmin(): Admin
    {
        return Admin::query()->create([
            'nama' => 'Admin Skillin Document Test',
            'username' => 'admin-skillin-document-test',
            'password_hash' => 'password',
        ]);
    }

    private function configureLmsClient(): void
    {
        config([
            'services.lms_skillin.base_url' => 'https://lms.example.test',
            'services.lms_skillin.api_token' => 'test-skillin-api-token',
        ]);
    }
}
