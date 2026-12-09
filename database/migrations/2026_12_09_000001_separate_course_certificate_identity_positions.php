<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $templates = DB::table('template_sertifikat')
            ->join('jenis_sertifikat', 'jenis_sertifikat.id_jenis', '=', 'template_sertifikat.id_jenis')
            ->whereIn('jenis_sertifikat.kode', ['KURSUS', '34'])
            ->select([
                'template_sertifikat.id_template',
                'template_sertifikat.konfigurasi_posisi',
            ])
            ->get();

        foreach ($templates as $template) {
            $configuration = json_decode((string) $template->konfigurasi_posisi, true) ?: [];

            $configuration['diberikan'] = array_replace(
                ['x' => 50, 'y' => 39, 'size' => 9, 'visible' => true],
                $configuration['diberikan'] ?? [],
                ['y' => 39],
            );
            $configuration['identitas'] = array_replace(
                ['x' => 50, 'y' => 47, 'size' => 11, 'visible' => true],
                $configuration['identitas'] ?? [],
                ['y' => 47],
            );

            DB::table('template_sertifikat')
                ->where('id_template', $template->id_template)
                ->update([
                    'konfigurasi_posisi' => json_encode($configuration),
                ]);
        }
    }

    public function down(): void
    {
        // Keep the explicit position configuration because it may have been customized after migration.
    }
};
