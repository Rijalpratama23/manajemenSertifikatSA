@props(['jenisSertifikat', 'reissueCertificate' => null])

<section class="certificate-issuance-step certificate-issuance-details">
    <h2><span>1</span> Jenis sertifikat</h2>
    <div class="certificate-issuance-fields-grid">
        <label class="certificate-issuance-field">
            <span>Jenis sertifikat <b>*</b></span>
            <select name="id_jenis" required data-issuance-type>
                <option value="">Pilih jenis sertifikat</option>
                @foreach ($jenisSertifikat as $jenis)
                    @php($template = $jenis->template->first())
                    <option
                        value="{{ $jenis->id_jenis }}"
                        data-template-id="{{ $template->id_template }}"
                        data-template-name="{{ $template->nama_template }}"
                        data-template-url="{{ route('certificate-templates.preview', $template) }}"
                        data-template-positions="{{ json_encode($template->konfigurasi_posisi ?? []) }}"
                        data-type-name="{{ $jenis->nama_jenis }}"
                        data-type-code="{{ $jenis->kode }}"
                        data-course-participants="{{ in_array($jenis->kode, ['KURSUS', '34'], true) || mb_strtolower(trim($jenis->nama_jenis)) === 'kursus' ? 'true' : 'false' }}"
                        @selected((string) old('id_jenis', $reissueCertificate?->id_jenis) === (string) $jenis->id_jenis)
                    >{{ $jenis->nama_jenis }}</option>
                @endforeach
            </select>
            @error('id_jenis') <small class="field-error">{{ $message }}</small> @enderror
        </label>
        <label class="certificate-issuance-field">
            <span>Tanggal terbit <b>*</b></span>
            <input type="date" name="tanggal_terbit" value="{{ old('tanggal_terbit', now()->toDateString()) }}" required data-issuance-date>
            @error('tanggal_terbit') <small class="field-error">{{ $message }}</small> @enderror
        </label>
        <label class="certificate-issuance-field">
            <span><span data-issuance-number-label>Nomor sertifikat</span> <b>*</b></span>
            <input
                type="text"
                name="nomor_sertifikat"
                value="{{ old('nomor_sertifikat') }}"
                maxlength="50"
                placeholder="Contoh: KURSUS/2026/0010"
                autocomplete="off"
                required
                data-issuance-number
            >
            <small class="certificate-issuance-number-hint" data-issuance-number-hint>
                Untuk beberapa peserta, angka urut akan dinaikkan otomatis dan tahun mengikuti tanggal terbit.
            </small>
            @error('nomor_sertifikat') <small class="field-error">{{ $message }}</small> @enderror
        </label>
    </div>
    <div class="certificate-issuance-number-preview" data-issuance-number-preview hidden>
        <p data-issuance-number-summary aria-live="polite"></p>
        <details data-issuance-number-list hidden>
            <summary>Lihat nomor untuk setiap peserta</summary>
            <ol data-issuance-number-items></ol>
        </details>
    </div>
    <input type="hidden" name="id_template" value="{{ old('id_template') }}" data-issuance-template-id>
    <p class="certificate-issuance-template-used" data-issuance-template-used hidden></p>
</section>
