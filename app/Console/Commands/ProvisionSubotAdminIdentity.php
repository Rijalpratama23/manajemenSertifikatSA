<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\SubotAdminIdentityMapping;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProvisionSubotAdminIdentity extends Command
{
    protected $signature = 'subot:sso-map-admin
        {issuer : Issuer Subot yang diverifikasi}
        {subject : Subject Subot yang diverifikasi}
        {admin_id : ID admin lokal yang diverifikasi}';

    protected $description = 'Memetakan identitas Subot ke admin lokal secara eksplisit';

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Command ini hanya boleh dijalankan pada environment local.');

            return self::FAILURE;
        }

        $issuer = trim((string) $this->argument('issuer'));
        $subject = (string) $this->argument('subject');
        $adminId = (int) $this->argument('admin_id');

        if ($issuer === '' || $subject === '' || $adminId < 1) {
            $this->error('Issuer, subject, dan admin_id harus diisi dengan benar.');

            return self::FAILURE;
        }

        if (! Admin::query()->whereKey($adminId)->exists()) {
            $this->error('Admin lokal tidak ditemukan.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($issuer, $subject, $adminId): void {
                if (
                    SubotAdminIdentityMapping::query()
                        ->where('issuer', $issuer)
                        ->where('subject', $subject)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'identity' => 'Identitas issuer + subject sudah dipetakan.',
                    ]);
                }

                if (
                    SubotAdminIdentityMapping::query()
                        ->where('admin_id', $adminId)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'admin_id' => 'Admin lokal sudah memiliki pemetaan identitas.',
                    ]);
                }

                SubotAdminIdentityMapping::query()->create([
                    'issuer' => $issuer,
                    'subject' => $subject,
                    'admin_id' => $adminId,
                ]);
            });
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::FAILURE;
        }

        $this->info('Pemetaan identitas Subot berhasil dibuat.');

        return self::SUCCESS;
    }
}
