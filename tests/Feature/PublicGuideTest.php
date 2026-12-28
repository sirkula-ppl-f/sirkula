<?php

namespace Tests\Feature;

use App\Models\Guide;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_dapat_membuka_halaman_panduan_publik(): void
    {
        $this->get(route('guides.public.index'))
            ->assertOk()
            ->assertSee('Panduan & Edukasi SIRKULA', false);
    }

    public function test_hanya_panduan_terbit_yang_ditampilkan(): void
    {
        $published = Guide::factory()->create([
            'title' => 'Panduan Publik',
            'body' => 'Isi panduan yang sudah diterbitkan.',
            'status' => 'published',
        ]);

        Guide::factory()->draft()->create([
            'title' => 'Panduan Draf',
        ]);

        Guide::factory()->archived()->create([
            'title' => 'Panduan Arsip',
        ]);

        $this->get(route('guides.public.index'))
            ->assertOk()
            ->assertSee('Panduan Publik')
            ->assertDontSee('Panduan Draf')
            ->assertDontSee('Panduan Arsip');

        $this->assertSame(1, $published->fresh()->views_count);
    }

    public function test_pesan_tampil_ketika_belum_ada_panduan_terbit(): void
    {
        Guide::factory()->draft()->create();

        $this->get(route('guides.public.index'))
            ->assertOk()
            ->assertSee('Belum ada panduan yang dipublikasikan.');
    }
}
