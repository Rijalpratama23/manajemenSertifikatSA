<?php

namespace App\Services;

use App\Models\Sertifikat;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

class CertificateZipService
{
    public function download(Collection $certificates, string $archiveName): BinaryFileResponse
    {
        abort_unless(class_exists(ZipArchive::class), 501, 'Unduhan massal memerlukan ekstensi PHP Zip.');

        if ($certificates->isEmpty()) {
            throw ValidationException::withMessages([
                'download' => 'Tidak ada sertifikat yang sesuai untuk diunduh.',
            ]);
        }

        $disk = Storage::disk(config('certificate-issuance.pdf_disk', 'local'));
        foreach ($certificates as $certificate) {
            if (
                $certificate->pdf_status !== Sertifikat::PDF_STATUS_COMPLETED
                || ! $certificate->berkas_pdf
                || ! $disk->exists($certificate->berkas_pdf)
            ) {
                throw ValidationException::withMessages([
                    'download' => "PDF sertifikat {$certificate->nomor_sertifikat} belum tersedia. ZIP tidak dibuat agar unduhan tidak terpotong.",
                ]);
            }
        }

        $archivePath = tempnam(storage_path('app'), 'certificate-archive-');
        if ($archivePath === false) {
            throw new RuntimeException('File sementara untuk arsip ZIP tidak dapat dibuat.');
        }

        $archive = new ZipArchive;
        if ($archive->open($archivePath, ZipArchive::OVERWRITE) !== true) {
            $this->deleteTemporaryFile($archivePath);
            throw new RuntimeException('Arsip ZIP sertifikat tidak dapat dibuat.');
        }

        $temporaryPdfPaths = [];
        $archiveClosed = false;
        try {
            foreach ($certificates as $certificate) {
                $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $certificate->nomor_sertifikat).'.pdf';
                $temporaryPdfPath = $this->stagePdf($disk, $certificate->berkas_pdf);
                $temporaryPdfPaths[] = $temporaryPdfPath;

                if (! $archive->addFile($temporaryPdfPath, $filename)) {
                    throw new RuntimeException("PDF sertifikat {$certificate->nomor_sertifikat} gagal ditambahkan ke arsip ZIP.");
                }
            }

            if (! $archive->close()) {
                throw new RuntimeException('Arsip ZIP sertifikat gagal diselesaikan.');
            }
            $archiveClosed = true;
        } finally {
            if (! $archiveClosed) {
                $archive->close();
                $this->deleteTemporaryFile($archivePath);
            }

            foreach ($temporaryPdfPaths as $temporaryPdfPath) {
                $this->deleteTemporaryFile($temporaryPdfPath);
            }
        }

        return response()->download($archivePath, $archiveName)
            ->deleteFileAfterSend(true);
    }

    private function stagePdf(FilesystemAdapter $disk, string $path): string
    {
        $source = $disk->readStream($path);
        if (! is_resource($source)) {
            throw new RuntimeException("PDF {$path} gagal dibaca dari penyimpanan.");
        }

        $temporaryPath = tempnam(storage_path('app'), 'certificate-pdf-');
        if ($temporaryPath === false) {
            fclose($source);
            throw new RuntimeException('File sementara untuk PDF arsip ZIP tidak dapat dibuat.');
        }

        $destination = fopen($temporaryPath, 'wb');
        if ($destination === false) {
            fclose($source);
            $this->deleteTemporaryFile($temporaryPath);
            throw new RuntimeException('File sementara untuk PDF arsip ZIP tidak dapat dibuka.');
        }

        try {
            $copiedBytes = stream_copy_to_stream($source, $destination);
        } catch (Throwable $exception) {
            fclose($source);
            fclose($destination);
            $this->deleteTemporaryFile($temporaryPath);
            throw $exception;
        }

        fclose($source);
        fclose($destination);

        if ($copiedBytes === false) {
            $this->deleteTemporaryFile($temporaryPath);
            throw new RuntimeException("PDF {$path} gagal disalin untuk arsip ZIP.");
        }

        return $temporaryPath;
    }

    private function deleteTemporaryFile(string $path): void
    {
        if (is_file($path) && ! unlink($path)) {
            logger()->warning('Gagal menghapus berkas sementara setelah mengunduh arsip sertifikat.', [
                'path' => $path,
            ]);
        }
    }
}
