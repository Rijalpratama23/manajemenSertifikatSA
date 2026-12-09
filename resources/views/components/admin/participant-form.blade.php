@props([
    'participant' => null,
    'action',
    'submitLabel',
    'cancelUrl',
    'method' => 'POST',
    'modal' => false,
    'editMode' => false,
    'idPrefix' => '',
    'courseContext' => false,
    'selectedType' => '',
])

<form
    class="participant-form {{ $modal ? 'participant-modal-form' : '' }}"
    method="POST"
    action="{{ $action }}"
    data-participant-form-context="{{ $courseContext ? 'course' : 'general' }}"
>
    @csrf
    @if (strtoupper($method) !== 'POST')
        @method($method)
    @endif
    @if ($selectedType !== '')
        <input type="hidden" name="jenis" value="{{ $selectedType }}">
    @endif

    <x-forms.field
        id="nama"
        name="nama"
        label="Nama peserta"
        placeholder="Masukkan nama lengkap"
        :value="old('nama', $participant?->nama)"
        :maxlength="150"
        hint="Wajib diisi • Maks. 150 karakter"
        :id-prefix="$idPrefix"
    />

    @if ($courseContext || $participant !== null || $editMode)
        <x-forms.field
            id="nis"
            name="nis"
            label="NIS"
            placeholder="Masukkan NIS peserta"
            :maxlength="32"
            :value="old('nis', $participant?->nis)"
            :required="$courseContext || $participant?->nis !== null"
            :hint="$courseContext
                ? 'Wajib untuk input manual. Data dari Subot dapat belum memiliki NIS.'
                : 'NIS digunakan sebagai data peserta; integrasi Subot menggunakan ID siswa stabil.'"
            inputmode="numeric"
            :id-prefix="$idPrefix"
        />
    @endif

    @if ($courseContext || $participant !== null || $editMode)
        <x-forms.field
            id="tempat_lahir"
            name="tempat_lahir"
            label="Tempat lahir"
            placeholder="Contoh: Sukabumi"
            :value="old('tempat_lahir', $participant?->tempat_lahir)"
            :maxlength="100"
            :required="false"
            hint="Opsional • Dicetak pada sertifikat Kursus jika tersedia"
            :id-prefix="$idPrefix"
        />

        <x-forms.field
            id="tanggal_lahir"
            name="tanggal_lahir"
            label="Tanggal lahir"
            type="date"
            :value="old('tanggal_lahir', $participant?->tanggal_lahir?->toDateString())"
            :required="false"
            hint="Opsional • Dicetak pada sertifikat Kursus jika tersedia"
            :id-prefix="$idPrefix"
        />
    @endif

    @if (! $courseContext)
        <x-forms.field
            id="email"
            name="email"
            label="Email"
            type="email"
            placeholder="nama@email.com"
            :value="old('email', $participant?->email)"
            :maxlength="150"
            :required="false"
            hint="Opsional • Format email yang benar • Maks. 150 karakter"
            :id-prefix="$idPrefix"
        />
    @endif

    <x-forms.field
        id="asal_instansi"
        name="asal_instansi"
        label="Asal Sekolah/Universitas"
        placeholder="Masukkan nama sekolah/universitas (opsional)"
        :value="old('asal_instansi', $participant?->asal_instansi)"
        :maxlength="150"
        :required="false"
        hint="Opsional • Maks. 150 karakter"
        :id-prefix="$idPrefix"
    />

    <div class="participant-form-actions {{ $modal ? 'participant-modal-actions' : '' }}">
        @if ($modal)
            <button class="participant-modal-cancel" type="button" data-close-participant-modal>Batal</button>
        @else
            <a class="participant-action" href="{{ $cancelUrl }}">Batal</a>
        @endif
        <button class="participant-primary-button" type="submit">{{ $submitLabel }}</button>
    </div>
</form>
