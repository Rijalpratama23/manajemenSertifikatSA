<?php

namespace App\Http\Controllers;

use App\Models\Sertifikat;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VerifikasiSertifikatController extends Controller
{
    public function show(string $token): View
    {
        $sertifikat = Sertifikat::query()
            ->with([
                'peserta:id_peserta,nama',
                'jenis:id_jenis,nama_jenis',
            ])
            ->where('token_publik', $token)
            ->firstOrFail();
        $hasPdf = $sertifikat->isAktif()
            && $sertifikat->berkas_pdf
            && Storage::disk(config('certificate-issuance.pdf_disk', 'local'))
                ->exists($sertifikat->berkas_pdf);

        return view('certificates.verify', compact('sertifikat', 'hasPdf'));
    }

    public function preview(string $token): StreamedResponse
    {
        $sertifikat = $this->findActiveCertificate($token);
        $disk = Storage::disk(config('certificate-issuance.pdf_disk', 'local'));
        abort_unless($disk->exists($sertifikat->berkas_pdf), 404);
        $filename = $this->filename($sertifikat);

        return $disk->response(
            $sertifikat->berkas_pdf,
            $filename,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ],
            'inline',
        );
    }

    public function download(string $token): StreamedResponse
    {
        $sertifikat = $this->findActiveCertificate($token);
        $disk = Storage::disk(config('certificate-issuance.pdf_disk', 'local'));
        abort_unless($disk->exists($sertifikat->berkas_pdf), 404);

        return $disk->download($sertifikat->berkas_pdf, $this->filename($sertifikat));
    }

    private function findActiveCertificate(string $token): Sertifikat
    {
        $sertifikat = Sertifikat::query()
            ->where('token_publik', $token)
            ->firstOrFail();

        abort_unless($sertifikat->isAktif() && $sertifikat->berkas_pdf, 404);

        return $sertifikat;
    }

    private function filename(Sertifikat $sertifikat): string
    {
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $sertifikat->nomor_sertifikat);
        $filename = trim($filename ?: '', '.-');

        return ($filename !== '' ? $filename : 'sertifikat').'.pdf';
    }
}
