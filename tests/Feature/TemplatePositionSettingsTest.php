<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\JenisSertifikat;
use App\Models\TemplateSertifikat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplatePositionSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_course_template_places_the_period_below_the_description(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-course-template-position-test',
            'password_hash' => 'password',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'KURSUS',
            'nama_jenis' => 'Kursus',
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-templates.create', ['jenis' => $type->id_jenis]))
            ->assertOk()
            ->assertSee('name="posisi[tanggal][y]" value="74"', false);
    }

    public function test_position_settings_accept_decimal_commas_and_keep_hidden_element_coordinates(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-template-position-test',
            'password_hash' => 'password',
        ]);
        $type = JenisSertifikat::query()->create([
            'kode' => 'MAGANG',
            'nama_jenis' => 'Magang',
            'aktif' => true,
        ]);
        $template = TemplateSertifikat::query()->create([
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'berkas_desain' => 'certificate-templates/background.png',
            'konfigurasi_posisi' => [
                'judul' => ['x' => 45.5, 'y' => 18.25, 'size' => 30, 'visible' => true],
                'diberikan' => ['x' => 62.5, 'y' => 35.25, 'size' => 13, 'visible' => true],
            ],
            'aktif' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('certificate-templates.create', ['jenis' => $type->id_jenis]))
            ->assertOk()
            ->assertSee('NIS / Nomor Induk Peserta')
            ->assertSee('posisi[identitas][x]', false)
            ->assertSee('Area Foto 3 × 4 (Kursus)')
            ->assertSee('posisi[foto][x]', false);

        $this->actingAs($admin)
            ->get(route('certificate-templates.edit', $template))
            ->assertOk()
            ->assertSee('type="text" inputmode="decimal"', false)
            ->assertSee('NIS / Nomor Induk Peserta')
            ->assertSee('posisi[identitas][x]', false)
            ->assertSee('Periode 1 Nov 2026 – 23 Nov 2026')
            ->assertDontSee('Direktur Sukarobot Academy')
            ->assertDontSee('preview-sample-organization', false)
            ->assertDontSee('preview-sample-signature', false);

        $this->put(route('certificate-templates.update', $template), [
            'id_jenis' => $type->id_jenis,
            'nama_template' => 'Template Magang',
            'aktif' => '1',
            'posisi' => [
                'judul' => [
                    'x' => '50,3',
                    'y' => '44,7',
                    'size' => '31',
                    'visible' => '1',
                ],
                'identitas' => [
                    'x' => '54,5',
                    'y' => '51,2',
                    'size' => '12',
                    'visible' => '0',
                ],
                'foto' => [
                    'x' => '70,2',
                    'y' => '75,5',
                    'size' => '10,5',
                    'visible' => '1',
                ],
                'diberikan' => ['visible' => '0'],
            ],
        ])->assertRedirect(route('certificate-templates.index'));

        $position = $template->fresh()->konfigurasi_posisi;
        $this->assertSame(50.3, $position['judul']['x']);
        $this->assertSame(44.7, $position['judul']['y']);
        $this->assertSame(54.5, $position['identitas']['x']);
        $this->assertSame(51.2, $position['identitas']['y']);
        $this->assertFalse($position['identitas']['visible']);
        $this->assertSame(70.2, $position['foto']['x']);
        $this->assertSame(75.5, $position['foto']['y']);
        $this->assertSame(10.5, $position['foto']['size']);
        $this->assertTrue($position['foto']['visible']);
        $this->assertSame(62.5, $position['diberikan']['x']);
        $this->assertSame(35.25, $position['diberikan']['y']);
        $this->assertFalse($position['diberikan']['visible']);
    }
}
