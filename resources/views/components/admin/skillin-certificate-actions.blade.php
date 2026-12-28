@props(['participant', 'selectedProgram' => ''])

@php
    $certificates = $participant->skillinCertificates;
    if ($selectedProgram !== '') {
        $certificates = $certificates->where('skillin_program_id', (int) $selectedProgram)->values();
    }
@endphp

@if ($certificates->isEmpty())
    —
@elseif ($certificates->count() === 1)
    @php($certificate = $certificates->first())
    <div class="participant-row-actions">
        <a
            class="participant-action"
            href="{{ route('participants.skillin-certificates.view', ['peserta' => $participant, 'certificate' => $certificate]) }}"
            target="_blank"
            rel="noopener noreferrer"
        >Lihat</a>
        <a
            class="participant-action"
            href="{{ route('participants.skillin-certificates.download', ['peserta' => $participant, 'certificate' => $certificate]) }}"
        >Unduh PDF</a>
    </div>
@else
    <div class="participant-row-actions" data-skillin-certificate-actions>
        <button
            class="participant-action"
            type="button"
            data-open-skillin-certificate-dialog
            aria-haspopup="dialog"
            aria-controls="skillin-certificate-dialog-{{ $participant->id_peserta }}"
        >Sertifikat</button>
        <dialog
            id="skillin-certificate-dialog-{{ $participant->id_peserta }}"
            class="participant-modal skillin-certificate-modal"
            aria-labelledby="skillin-certificate-title-{{ $participant->id_peserta }}"
            data-skillin-certificate-dialog
        >
            <div class="participant-modal-content">
                <header class="participant-modal-header">
                    <h2 id="skillin-certificate-title-{{ $participant->id_peserta }}">Sertifikat {{ $participant->nama }}</h2>
                    <p>Pilih program untuk melihat atau mengunduh sertifikat.</p>
                </header>
                <ul class="skillin-certificate-list">
                    @foreach ($certificates as $certificate)
                        <li class="skillin-certificate-list-item">
                            <span class="skillin-certificate-program">
                                <strong>{{ $certificate->program?->name ?? 'Program tidak tersedia' }}</strong>
                                <small>Terbit {{ $certificate->issued_at?->format('d/m/Y') ?? '—' }}</small>
                            </span>
                            <span class="skillin-certificate-actions">
                                <a
                                    class="participant-action"
                                    href="{{ route('participants.skillin-certificates.view', ['peserta' => $participant, 'certificate' => $certificate]) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >Lihat</a>
                                <a
                                    class="participant-action"
                                    href="{{ route('participants.skillin-certificates.download', ['peserta' => $participant, 'certificate' => $certificate]) }}"
                                >Unduh PDF</a>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <div class="participant-modal-actions">
                    <button class="participant-modal-cancel" type="button" data-close-skillin-certificate-dialog>Tutup</button>
                </div>
            </div>
        </dialog>
    </div>
@endif
