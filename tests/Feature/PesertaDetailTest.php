<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Peserta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PesertaDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_a_participant_detail_page_without_certificates(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-participant-detail-test',
            'password_hash' => 'password',
        ]);
        $participant = Peserta::query()->create([
            'nama' => 'Rijal Pratama',
            'email' => 'rijal@example.test',
            'asal_instansi' => 'Universitas Nusa Putra',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.show', $participant))
            ->assertOk()
            ->assertSee('Detail Peserta')
            ->assertSee('Rijal Pratama')
            ->assertSee('Universitas Nusa Putra')
            ->assertSee('Jumlah sertifikat')
            ->assertSee('Peserta ini belum memiliki sertifikat.')
            ->assertSee(route('participants.edit', $participant));
    }

    public function test_participant_edit_modal_renders_all_fields_before_a_row_is_selected(): void
    {
        $admin = Admin::query()->create([
            'nama' => 'Admin Test',
            'username' => 'admin-participant-edit-modal-test',
            'password_hash' => 'password',
        ]);
        Peserta::query()->create([
            'nama' => 'Rijal Pratama',
            'nis' => '202600123',
            'email' => 'rijal@example.test',
            'asal_instansi' => 'Universitas Nusa Putra',
        ]);

        $this->actingAs($admin)
            ->get(route('participants.index'))
            ->assertOk()
            ->assertSee('data-open-edit-participant', false)
            ->assertSee('id="edit-nama"', false)
            ->assertSee('id="edit-nis"', false)
            ->assertSee('id="edit-tempat_lahir"', false)
            ->assertSee('id="edit-tanggal_lahir"', false)
            ->assertSee('id="edit-email"', false)
            ->assertSee('id="edit-asal_instansi"', false);
    }
}
