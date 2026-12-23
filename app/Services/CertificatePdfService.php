<?php

namespace App\Services;

use App\Models\Sertifikat;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class CertificatePdfService
{
    private const MAX_BACKGROUND_DIMENSION = 1800;

    public function __construct(private SubotTrainerDirectory $trainerDirectory) {}

    public function render(Sertifikat $sertifikat): string
    {
        $disk = Storage::disk('local');
        $templatePath = $sertifikat->template->berkas_desain;

        if (! $disk->exists($templatePath)) {
            throw new RuntimeException('Berkas desain template sertifikat tidak ditemukan.');
        }

        $mimeType = $disk->mimeType($templatePath);
        if (! in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
            throw new RuntimeException('Berkas desain template harus berupa PNG atau JPG.');
        }

        $backgroundContents = $disk->get($templatePath);
        $backgroundInfo = getimagesizefromstring($backgroundContents);
        if ($backgroundInfo === false) {
            throw new RuntimeException('Berkas desain template sertifikat tidak dapat dibaca sebagai gambar.');
        }

        [$backgroundWidth, $backgroundHeight] = $backgroundInfo;
        if (max($backgroundWidth, $backgroundHeight) > self::MAX_BACKGROUND_DIMENSION) {
            $backgroundContents = $this->resizeBackground($backgroundContents, $backgroundWidth, $backgroundHeight);
            $mimeType = 'image/png';
        }

        $background = sprintf('data:%s;base64,%s', $mimeType, base64_encode($backgroundContents));
        $verificationUrl = route('certificates.verify', $sertifikat->token_publik);
        $qrCode = (new Builder(
            writer: new PngWriter(),
            data: $verificationUrl,
            size: 150,
            margin: 0,
        ))->build()->getDataUri();

        $courseCertificate = in_array($sertifikat->jenis->kode, ['KURSUS', '34'], true)
            || mb_strtolower(trim($sertifikat->jenis->nama_jenis)) === 'kursus';
        $support = (array) ($sertifikat->data_pendukung ?? []);
        $trainerSignature = '';
        if ($courseCertificate) {
            $signaturePath = $support['trainer']['signature_path'] ?? null;
            if (! is_string($signaturePath) || $signaturePath === '') {
                throw new RuntimeException('Sertifikat kursus tidak memiliki snapshot tanda tangan trainer.');
            }
            $trainerSignature = $this->trainerDirectory->signatureDataUri($signaturePath);
        }

        return Pdf::loadView('certificates.pdf', compact(
            'sertifikat',
            'background',
            'qrCode',
            'courseCertificate',
            'trainerSignature',
        ))
            ->setPaper('a4', 'landscape')
            ->output();
    }

    private function resizeBackground(string $contents, int $width, int $height): string
    {
        if (! function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Ekstensi GD diperlukan untuk menyiapkan gambar latar sertifikat beresolusi tinggi.');
        }

        $source = imagecreatefromstring($contents);
        if ($source === false) {
            throw new RuntimeException('Gambar latar sertifikat gagal dibuka untuk penyesuaian resolusi.');
        }

        $scale = self::MAX_BACKGROUND_DIMENSION / max($width, $height);
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($resized === false) {
            imagedestroy($source);
            throw new RuntimeException('Memori tidak cukup untuk menyiapkan gambar latar sertifikat.');
        }

        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        if (! imagecopyresampled(
            $resized,
            $source,
            0,
            0,
            0,
            0,
            $targetWidth,
            $targetHeight,
            $width,
            $height,
        )) {
            imagedestroy($source);
            imagedestroy($resized);
            throw new RuntimeException('Gambar latar sertifikat gagal disesuaikan.');
        }

        imagedestroy($source);
        ob_start();
        $encoded = imagepng($resized);
        $resizedContents = ob_get_clean();
        imagedestroy($resized);

        if (! $encoded || ! is_string($resizedContents)) {
            throw new RuntimeException('Gambar latar sertifikat gagal dikodekan setelah penyesuaian resolusi.');
        }

        return $resizedContents;
    }
}
