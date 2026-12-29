<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Material;
use App\Models\ReferencePrice;
use App\Models\Region;
use App\Models\User;
use App\Services\ReferencePriceService;
use App\Support\RequestId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use LogicException;
use Tests\TestCase;

/**
 * Log audit (FR-021) untuk penerbitan harga acuan (PBI-05).
 */
class ReferencePriceAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private const REQUEST_ID = 'req-harga-acuan-0001';

    private const USER_AGENT = 'SirkulaTest/1.0';

    private const ALASAN = 'Menerbitkan harga acuan Plastik PET di Provinsi Contoh sebesar Rp 3.500/kg, berlaku mulai 11 Nov 2026.';

    private User $admin;

    private Material $material;

    private Region $provinsi;

    protected function setUp(): void
    {
        parent::setUp();

        // 12.00 WIB, 11 November 2026.
        $this->travelTo(Carbon::parse('2026-11-11 05:00:00', 'UTC'));

        $this->admin = User::factory()->admin()->create();
        $this->material = Material::factory()->create(['name' => 'Plastik PET']);
        $this->provinsi = Region::create(['name' => 'Provinsi Contoh', 'code' => 'P1']);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function dataValid(array $override = []): array
    {
        return array_merge([
            'material_id' => (string) $this->material->id,
            'region_id' => (string) $this->provinsi->id,
            'price_per_kg' => '3500',
            'effective_date' => '2026-11-11',
            'source' => 'Survei harga pengepul',
        ], $override);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function terbitkanSebagaiAdmin(array $data): TestResponse
    {
        return $this->actingAs($this->admin)
            ->withHeaders([RequestId::HEADER => self::REQUEST_ID, 'User-Agent' => self::USER_AGENT])
            ->post(route('admin.reference-prices.store'), $data);
    }

    public function test_penerbitan_harga_acuan_tercatat_satu_kali(): void
    {
        $this->terbitkanSebagaiAdmin($this->dataValid())
            ->assertRedirect(route('admin.reference-prices.index'));

        $price = ReferencePrice::sole();
        $audit = AuditLog::sole();

        $this->assertSame($this->admin->id, (int) $audit->user_id);
        $this->assertSame('REFERENCE_PRICE_PUBLISHED', $audit->action);
        $this->assertSame(ReferencePrice::class, $audit->entity_type);
        $this->assertSame($price->id, $audit->entity_id);
        $this->assertSame(AuditLog::RESULT_SUCCESS, $audit->result);
        $this->assertSame(self::REQUEST_ID, $audit->request_id);
        $this->assertSame(self::ALASAN, $audit->reason);
        $this->assertSame('127.0.0.1', $audit->ip_address);
        $this->assertSame(self::USER_AGENT, $audit->user_agent);
        $this->assertSame('2026-11-11 05:00:00', $audit->created_at->toDateTimeString());
    }

    public function test_penerbitan_yang_ditolak_validasi_tidak_tercatat(): void
    {
        $this->terbitkanSebagaiAdmin($this->dataValid(['price_per_kg' => '0']))
            ->assertSessionHasErrors('price_per_kg');

        $this->assertDatabaseCount('reference_prices', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_penerbitan_batal_bila_audit_gagal_ditulis(): void
    {
        AuditLog::creating(fn () => throw new LogicException('Audit gagal ditulis.'));
        $galat = null;

        try {
            $this->withoutExceptionHandling()->terbitkanSebagaiAdmin($this->dataValid());
        } catch (LogicException $e) {
            $galat = $e;
        }

        $this->assertSame('Audit gagal ditulis.', $galat?->getMessage());
        $this->assertDatabaseCount('reference_prices', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_penerbitan_dari_service_tanpa_login_tetap_mencatat_admin_penerbit(): void
    {
        $price = app(ReferencePriceService::class)->publish($this->dataValid(), $this->admin);

        $audit = AuditLog::sole();
        $this->assertSame($this->admin->id, (int) $audit->user_id);
        $this->assertSame($price->id, $audit->entity_id);
        $this->assertSame(self::ALASAN, $audit->reason);
    }

    public function test_log_audit_menampilkan_label_dan_filter_target_harga_acuan(): void
    {
        $this->terbitkanSebagaiAdmin($this->dataValid());
        $this->flushSession();

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['target' => 'reference_price']))
            ->assertOk()
            ->assertSee('Penerbitan Harga Acuan')
            ->assertSee(self::ALASAN);
    }
}
