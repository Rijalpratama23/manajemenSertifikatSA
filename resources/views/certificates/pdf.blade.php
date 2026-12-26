<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    @php
        $courseCertificate = in_array($sertifikat->jenis->kode, ['KURSUS', '34'], true)
            || mb_strtolower(trim($sertifikat->jenis->nama_jenis)) === 'kursus';
        $support = (array) ($sertifikat->data_pendukung ?? []);
        $birthDetails = collect([
            $sertifikat->peserta->tempat_lahir,
            $sertifikat->peserta->tanggal_lahir?->locale('id')->translatedFormat('j F Y'),
        ])->filter()->implode(', ');
        $position = array_replace_recursive([
            'judul' => ['x' => 50, 'y' => 17, 'size' => 30],
            'diberikan' => ['x' => 50, 'y' => 31, 'size' => 13],
            'nama' => ['x' => 50, 'y' => 40, 'size' => 25],
            'jabatan_direktur' => ['x' => 50, 'y' => 79, 'size' => 11],
            'direktur' => ['x' => 50, 'y' => 84, 'size' => 11],
            'identitas' => ['x' => 51.5, 'y' => 48, 'size' => 11],
            'foto' => ['x' => 75, 'y' => 77, 'size' => 8.55],
            'nomor' => ['x' => 22, 'y' => 86, 'size' => 11],
            'deskripsi' => ['x' => 50, 'y' => 58, 'size' => 15],
            'tanggal' => ['x' => 50, 'y' => 76, 'size' => 13],
            'qr' => $courseCertificate
                ? ['x' => 25, 'y' => 77, 'size' => 9]
                : ['x' => 82, 'y' => 86, 'size' => 12],
        ], (array) ($sertifikat->template->konfigurasi_posisi ?? []));

        $pdfPosition = function (array $item, string $axis): string {
            $percentage = (float) ($item[$axis] ?? 50);
            $dimension = $axis === 'x' ? 297 : 210;
            return number_format($dimension * $percentage / 100, 2, '.', '').'mm';
        };
        $photoWidth = 297 * (float) $position['foto']['size'] / 100;
        $photoHeight = $photoWidth * 4 / 3;
        $qrSize = number_format(297 * (float) $position['qr']['size'] / 100, 2, '.', '').'mm';
        $qrOffset = number_format(297 * (float) $position['qr']['size'] / 200, 2, '.', '').'mm';
    @endphp
    <style>
        @page { margin: 0; size: A4 landscape; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #243445; font-family: "Times New Roman", Times, serif; }
        .certificate { position: relative; width: 297mm; height: 210mm; overflow: hidden; }
        .background { position: absolute; inset: 0; width: 297mm; height: 210mm; }
        .content { position: absolute; inset: 0; text-align: center; }
        .title { position: absolute; top: 26mm; left: 20mm; width: 257mm; font-size: 30pt; letter-spacing: 5pt; font-weight: bold; }
        .given { position: absolute; top: 59mm; left: 20mm; width: 257mm; font-size: 13pt; }
        .director-title { position: absolute; width: 180mm; margin-left: -90mm; text-align: center; }
        .name { position: absolute; top: 72mm; left: 20mm; width: 257mm; font-size: 25pt; font-weight: bold; }
        .director-name { position: absolute; width: 100mm; margin-left: -50mm; text-align: center; font-weight: bold; text-decoration: underline; }
        .description { position: absolute; top: 105mm; left: 32mm; width: 233mm; font-size: 15pt; line-height: 1.5; }
        .details { position: absolute; top: 145mm; left: 32mm; width: 233mm; font-size: 13pt; }
        .number { position: absolute; left: 22mm; bottom: 18mm; text-align: left; font-size: 10pt; }
        .verification { position: absolute; right: 20mm; bottom: 16mm; width: 31mm; height: 31mm; }
        .participant-identity { position: absolute; margin-top: -0.5em; font-size: 11pt; font-weight: bold; text-align: left; }
        .participant-identity table { margin: 0 auto; border-collapse: collapse; }
        .participant-identity td { padding: 0 1.5mm 1.5mm 0; vertical-align: top; text-align: left; }
        .participant-identity td:first-child { min-width: 39mm; }
        .participant-identity td:nth-child(2) { padding-right: 1.5mm; text-align: center; }
        .photo-placeholder { position: absolute; display: flex; align-items: center; justify-content: center; border: 0.5mm solid #243445; color: #243445; font-size: 11pt; font-weight: bold; }
        .course-assessment-page { position: relative; width: 297mm; height: 210mm; color: #202a35; font-size: 11pt; }
        .course-assessment-layout { position: absolute; inset: 0; width: 297mm; height: 210mm; }
        .course-assessment-identity { position: absolute; top: 22mm; left: 11.5%; width: 42%; border-collapse: collapse; font-size: 12pt; font-weight: bold; }
        .course-assessment-identity td { padding: 0.8mm 1mm; vertical-align: top; }
        .course-assessment-identity td:first-child { width: 40mm; }
        .course-assessment-identity td:nth-child(2) { width: 7mm; }
        .course-assessment-header { position: absolute; top: 49mm; left: 0; width: 100%; text-align: center; }
        .course-assessment-header h1 { margin: 0; font-size: 13pt; }
        .course-assessment-table { position: absolute; top: 62mm; left: 11.5%; width: 78%; border-collapse: collapse; table-layout: fixed; }
        .course-assessment-table th,
        .course-assessment-table td { padding: 1.5mm 2.5mm; border: 0.3mm solid #303942; font-size: 11pt; line-height: 1.25; }
        .course-assessment-table th { text-align: center; }
        .course-assessment-table th:last-child,
        .course-assessment-table td:last-child { width: 24%; text-align: center; }
        .course-assessment-signatures { position: absolute; top: 141mm; left: 11.5%; width: 78%; height: 32mm; border-collapse: collapse; text-align: center; }
        .course-assessment-signatures td { width: 50%; height: 32mm; padding: 0 2mm 1mm; vertical-align: bottom; }
        .course-assessment-student-signature { position: relative; left: -30mm; }
        .course-assessment-trainer-signature { position: relative; left: 30mm; }
        .course-assessment-signature-image { display: block; width: 34mm; height: 13mm; margin: 0 auto; object-fit: contain; }
        .course-assessment-signature-space { height: 13mm; }
        .course-assessment-signature-name { display: block; font-weight: bold; text-decoration: underline; line-height: 1.15; }
        .course-assessment-signature-role { display: block; margin-top: 0.5mm; line-height: 1.1; }
    </style>
</head>
<body>
    <main class="certificate">
        <img class="background" src="{{ $background }}" alt="">
        <div class="content">
            @if ($position['judul']['visible'] ?? true)
                <div class="title" style="top: {{ $pdfPosition($position['judul'], 'y') }}; left: {{ $pdfPosition($position['judul'], 'x') }}; width: 90mm; margin-left:-45mm; margin-top:-0.5em; letter-spacing:normal; font-size: {{ $position['judul']['size'] }}pt;">SERTIFIKAT</div>
            @endif
            @if ($position['diberikan']['visible'] ?? true)
                <div class="given" style="top: {{ $pdfPosition($position['diberikan'], 'y') }}; left: {{ $pdfPosition($position['diberikan'], 'x') }}; width: 257mm; margin-left:-128.5mm; margin-top:-0.5em; font-size: {{ $position['diberikan']['size'] }}pt;">Direktur Sukarobot Academy Menyatakan Bahwa :</div>
            @endif
            @if (! $courseCertificate && ($position['nama']['visible'] ?? true))
                <div class="name" style="top: {{ $pdfPosition($position['nama'], 'y') }}; left: {{ $pdfPosition($position['nama'], 'x') }}; width: 160mm; margin-left:-80mm; margin-top:-0.5em; font-size: {{ $position['nama']['size'] }}pt;">{{ $sertifikat->peserta->nama }}</div>
            @endif
            @if ($position['direktur']['visible'] ?? true)
                <div class="director-name" style="top: {{ $pdfPosition($position['direktur'], 'y') }}; left: {{ $pdfPosition($position['direktur'], 'x') }}; margin-top: -0.5em; font-size: {{ $position['direktur']['size'] }}pt;">Japar Sidiq</div>
            @endif
            @if ($position['jabatan_direktur']['visible'] ?? true)
                <div class="director-title" style="top: {{ $pdfPosition($position['jabatan_direktur'], 'y') }}; left: {{ $pdfPosition($position['jabatan_direktur'], 'x') }}; margin-top: -0.5em; font-size: {{ $position['jabatan_direktur']['size'] }}pt;">Direktur Sukarobot Academy</div>
            @endif
            @if ($courseCertificate && ($position['identitas']['visible'] ?? true))
                <div class="participant-identity" style="top: {{ $pdfPosition($position['identitas'], 'y') }}; left: {{ $pdfPosition($position['identitas'], 'x') }}; width: 40%; margin-left: -20%; margin-top: -0.5em; font-size: {{ $position['identitas']['size'] }}pt;">
                    <table>
                        <tbody>
                            <tr>
                                <td>Nama</td>
                                <td>:</td>
                                <td>{{ $sertifikat->peserta->nama }}</td>
                            </tr>
                            <tr>
                                <td>Nomor Induk</td>
                                <td>:</td>
                                <td>{{ $sertifikat->peserta->nis ?: '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($position['deskripsi']['visible'] ?? true)
                <div class="description" style="top: {{ $pdfPosition($position['deskripsi'], 'y') }}; left: {{ $pdfPosition($position['deskripsi'], 'x') }}; width: 180mm; margin-left:-90mm; margin-top:-0.5em; font-size: {{ $position['deskripsi']['size'] }}pt;">
                    @if ($courseCertificate)
                        Telah menyelesaikan pembelajaran {{ $support['nama_kursus'] ?? 'kursus' }} tahun {{ $support['tahun_ajaran'] ?? '' }}
                        dengan prestasi <strong>{{ $support['prestasi'] ?? '' }}</strong>
                        pada level <strong>{{ $support['level'] ?? '' }}</strong>.
                    @else
                        {{ $sertifikat->deskripsi ?: 'telah menyelesaikan program '.$sertifikat->jenis->nama_jenis }}
                    @endif
                    <br>
                    @if ($sertifikat->deskripsi && ! $courseCertificate)
                        {{ $sertifikat->jenis->nama_jenis }}<br>
                    @endif
                </div>
            @endif
            @if ($position['tanggal']['visible'] ?? true)
                <div class="details" style="top: {{ $pdfPosition($position['tanggal'], 'y') }}; left: {{ $pdfPosition($position['tanggal'], 'x') }}; width: 180mm; margin-left:-90mm; margin-top:-0.5em; font-size: {{ $position['tanggal']['size'] }}pt;">
                    @if ($courseCertificate)
                        {{ $support['kota_terbit'] ?? '' }},
                        {{ \Illuminate\Support\Carbon::parse($support['tanggal_ttd'] ?? $sertifikat->tanggal_terbit)->locale('id')->translatedFormat('d F Y') }}
                    @else
                        periode {{ $sertifikat->periode_mulai->locale('id')->translatedFormat('j M Y') }}
                        – {{ $sertifikat->periode_selesai->locale('id')->translatedFormat('j M Y') }}
                        @if ($sertifikat->durasi) ({{ $sertifikat->durasi }}) @endif
                    @endif
                </div>
            @endif
            @if (
                ! $courseCertificate
                &&
                ($sertifikat->nilai || $sertifikat->predikat || $sertifikat->data_pendukung)
                && ($position['deskripsi']['visible'] ?? true)
            )
                <div class="details" style="top: 82mm; left: 32mm; width:233mm;">
                    @if ($sertifikat->nilai) Nilai {{ $sertifikat->nilai }} @endif
                    @if ($sertifikat->nilai && $sertifikat->predikat) · @endif
                    @if ($sertifikat->predikat) {{ $sertifikat->predikat }} @endif
                    @foreach (config('certificate-issuance.types.'.$sertifikat->jenis->kode.'.fields', []) as $field)
                        @if (! isset($field['column']) && ! empty($sertifikat->data_pendukung[$field['key']] ?? null))
                            <div>{{ $field['label'] }}: {{ $sertifikat->data_pendukung[$field['key']] }}</div>
                        @endif
                    @endforeach
                </div>
            @endif
            @if ($position['nomor']['visible'] ?? true)
                <div class="number" style="left: {{ $pdfPosition($position['nomor'], 'x') }}; top: {{ $pdfPosition($position['nomor'], 'y') }}; bottom:auto; width:80mm; margin-left:-40mm; margin-top:-0.5em; text-align:center; font-size: {{ $position['nomor']['size'] }}pt;">No : {{ $sertifikat->nomor_sertifikat }}</div>
            @endif
            @if ($position['qr']['visible'] ?? true)
                <img class="verification" style="left: {{ $pdfPosition($position['qr'], 'x') }}; top: {{ $pdfPosition($position['qr'], 'y') }}; right:auto; bottom:auto; margin-left:-{{ $qrOffset }}; margin-top:-{{ $qrOffset }}; width: {{ $qrSize }}; height: {{ $qrSize }};" src="{{ $qrCode }}" alt="QR verifikasi">
            @endif
            @if ($courseCertificate && ($position['foto']['visible'] ?? true))
                <div
                    class="photo-placeholder"
                    style="left: {{ $pdfPosition($position['foto'], 'x') }}; top: {{ $pdfPosition($position['foto'], 'y') }}; width: {{ number_format($photoWidth, 2, '.', '') }}mm; height: {{ number_format($photoHeight, 2, '.', '') }}mm; margin-left: -{{ number_format($photoWidth / 2, 2, '.', '') }}mm; margin-top: -{{ number_format($photoHeight / 2, 2, '.', '') }}mm;"
                    aria-label="Area foto 3 x 4"
                >3 x 4</div>
            @endif
        </div>
    </main>
    @if ($courseCertificate)
        @php
            $assessment = $support['assessment'] ?? [];
            $trainer = $support['trainer'] ?? [];
            $assessmentPages = array_chunk((array) ($assessment['criteria'] ?? []), 12);
        @endphp
        @foreach ($assessmentPages as $assessmentPageIndex => $assessmentCriteriaPage)
            <main class="course-assessment-page">
                <div class="course-assessment-layout">
                    <table class="course-assessment-identity">
                        <tbody>
                            <tr>
                                <td>Nama</td>
                                <td>:</td>
                                <td>{{ $sertifikat->peserta->nama }}</td>
                            </tr>
                            <tr>
                                <td>Nomor Induk</td>
                                <td>:</td>
                                <td>{{ $sertifikat->peserta->nis ?: '—' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <header class="course-assessment-header">
                        <h1>DAFTAR NILAI @if ($assessmentPageIndex > 0) — Lanjutan @endif</h1>
                    </header>
                    <table class="course-assessment-table">
                        <tbody>
                            @foreach ($assessmentCriteriaPage as $criterion)
                                <tr>
                                    <td>{{ $criterion['label'] }}</td>
                                    <td>{{ $criterion['grade'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($loop->last)
                        <table class="course-assessment-signatures">
                            <tbody>
                                <tr>
                                    <td>
                                        <div class="course-assessment-student-signature">
                                            <div class="course-assessment-signature-space"></div>
                                            <span class="course-assessment-signature-name">{{ $sertifikat->peserta->nama }}</span>
                                            <span class="course-assessment-signature-role">{{ $sertifikat->peserta->nis ?: '—' }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="course-assessment-trainer-signature">
                                            <img class="course-assessment-signature-image" src="{{ $trainerSignature }}" alt="">
                                            <span class="course-assessment-signature-name">{{ $trainer['name'] ?? 'Trainer' }}</span>
                                            <span class="course-assessment-signature-role">Trainer</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    @endif
                </div>
            </main>
        @endforeach
    @endif
</body>
</html>
