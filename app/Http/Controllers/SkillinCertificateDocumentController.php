<?php

namespace App\Http\Controllers;

use App\Models\Peserta;
use App\Models\SkillinCertificate;
use App\Services\SkillinLmsApiClient;
use App\Services\SkillinLmsApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class SkillinCertificateDocumentController extends Controller
{
    public function view(Peserta $peserta, int $certificate, SkillinLmsApiClient $lmsApiClient): Response
    {
        return $this->pdf($peserta, $certificate, 'inline', $lmsApiClient);
    }

    public function download(Peserta $peserta, int $certificate, SkillinLmsApiClient $lmsApiClient): Response
    {
        return $this->pdf($peserta, $certificate, 'attachment', $lmsApiClient);
    }

    private function pdf(
        Peserta $peserta,
        int $certificateId,
        string $disposition,
        SkillinLmsApiClient $lmsApiClient,
    ): Response {
        abort_if($peserta->lms_skillin_user_id === null, 404);

        $certificate = SkillinCertificate::query()
            ->with('program')
            ->where('id_peserta', $peserta->getKey())
            ->findOrFail($certificateId);

        try {
            $response = $lmsApiClient->get(
                "/api/v1/certificate-management/skillin/certificates/{$certificate->external_certificate_id}/pdf",
                ['disposition' => $disposition],
                'application/pdf',
            );
        } catch (SkillinLmsApiException $exception) {
            $upstreamStatus = $exception->httpStatus();
            $status = match ($upstreamStatus) {
                404 => 404,
                422 => 422,
                default => 502,
            };
            $message = match ($upstreamStatus) {
                404 => 'Sertifikat ini tidak ditemukan di LMS.',
                422 => 'PDF sertifikat historis ini belum tersedia karena file atau desain sumbernya '
                    .'tidak ditemukan di LMS. Hubungi administrator LMS untuk memulihkan data sumber; '
                    .'sertifikat tidak dibuat ulang dengan desain yang berbeda.',
                default => 'Sertifikat Skillin belum dapat diakses dari LMS. Silakan coba lagi.',
            };

            Log::warning('LMS Skillin API menolak pengambilan PDF sertifikat.', [
                'certificate_id' => $certificate->external_certificate_id,
                'participant_id' => $peserta->getKey(),
                'upstream_status' => $upstreamStatus,
            ]);

            abort($status, $message);
        } catch (ConnectionException|RuntimeException $exception) {
            Log::warning('Gagal mengambil PDF sertifikat Skillin dari LMS.', [
                'certificate_id' => $certificate->external_certificate_id,
                'participant_id' => $peserta->getKey(),
                'reason' => $exception->getMessage(),
            ]);

            abort(502, 'Sertifikat Skillin belum dapat diakses dari LMS. Silakan coba lagi.');
        }

        $contents = $response->body();
        if (
            ! str_starts_with((string) $response->header('Content-Type'), 'application/pdf')
            || ! str_starts_with($contents, '%PDF-')
        ) {
            Log::warning('LMS Skillin API returned an invalid certificate PDF.', [
                'certificate_id' => $certificate->external_certificate_id,
                'participant_id' => $peserta->getKey(),
            ]);

            abort(502, 'LMS tidak mengembalikan PDF sertifikat yang valid.');
        }

        $participantName = Str::slug($peserta->nama) ?: 'peserta';
        $programName = Str::slug($certificate->program?->name ?? '') ?: 'program';
        $filename = "Sertifikat-{$participantName}-{$programName}.pdf";

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
