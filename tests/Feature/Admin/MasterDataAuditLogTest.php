<?php

namespace Tests\Feature\Admin;

use App\Enums\ListingType;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Listing;
use App\Models\Material;
use App\Models\ReferencePrice;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\MaterialService;
use App\Support\RequestId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\TabelPemakaianSementara;
use Tests\TestCase;
use Throwable;

/**
 * Log audit (FR-021) untuk aksi admin atas kategori dan material (PBI-04).
 */
class MasterDataAuditLogTest extends TestCase
{
    use RefreshDatabase, TabelPemakaianSementara;

    private const REQUEST_ID = 'req-master-data-0001';

    private const USER_AGENT = 'SirkulaTest/1.0';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->freezeSecond();
    }

    private function sebagaiAdmin(): static
    {
        return $this->actingAs($this->admin)->withHeaders([
            RequestId::HEADER => self::REQUEST_ID,
            'User-Agent' => self::USER_AGENT,
        ]);
    }

    private function assertSatuAudit(string $action, Model $target, string $result, string $reason): void
    {
        $audit = AuditLog::sole();

        $this->assertSame($this->admin->id, (int) $audit->user_id);
        $this->assertSame($action, $audit->action);
        $this->assertSame($target::class, $audit->entity_type);
        $this->assertSame($target->getKey(), $audit->entity_id);
        $this->assertSame($result, $audit->result);
        $this->assertSame(self::REQUEST_ID, $audit->request_id);
        $this->assertSame($reason, $audit->reason);
        $this->assertSame('127.0.0.1', $audit->ip_address);
        $this->assertSame(self::USER_AGENT, $audit->user_agent);
        $this->assertSame(now()->toDateTimeString(), $audit->created_at->toDateTimeString());
    }

    /**
     * Gagal menulis audit harus membatalkan perubahan datanya (transaksi yang sama).
     */
    private function gagalkanAudit(): void
    {
        AuditLog::creating(fn () => throw new LogicException('Audit gagal ditulis.'));
    }

    private function jalankanDenganAuditGagal(callable $aksi): void
    {
        $this->gagalkanAudit();
        $galat = null;

        try {
            $aksi();
        } catch (LogicException $e) {
            $galat = $e;
        }

        $this->assertSame('Audit gagal ditulis.', $galat?->getMessage());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    /**
     * Hapus lewat HTTP dengan insert audit SUCCESS yang gagal karena QueryException 23000 asli dari
     * database (kolom wajib action dikosongkan). Baris REJECTED tetap bisa ditulis, jadi salah lapor
     * "sudah dipakai" akan terlihat sebagai baris REJECTED dan MasterDataInUseException.
     */
    private function hapusDenganAudit23000(string $route, Model $data): ?Throwable
    {
        AuditLog::creating(function (AuditLog $audit) {
            if ($audit->result === AuditLog::RESULT_SUCCESS) {
                $audit->action = null;
            }
        });

        try {
            $this->sebagaiAdmin()->withoutExceptionHandling()->delete(route($route, $data));
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function assertGalatAudit23000(?Throwable $galat): void
    {
        $this->assertInstanceOf(QueryException::class, $galat);
        $this->assertSame('23000', $galat->getCode());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // Kategori

    public function test_tambah_kategori_tercatat_satu_kali(): void
    {
        $this->sebagaiAdmin()
            ->post(route('admin.categories.store'), ['name' => 'Elektronik', 'description' => '', 'listing_types' => ['PRELOVED']])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertSatuAudit('CATEGORY_CREATED', Category::sole(), AuditLog::RESULT_SUCCESS, 'Kategori "Elektronik" berhasil ditambahkan.');
    }

    public function test_ubah_kategori_tercatat_satu_kali(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved)->create(['name' => 'Elektronik']);

        $this->sebagaiAdmin()
            ->put(route('admin.categories.update', $category), ['name' => 'Elektronik dan Gawai', 'description' => '', 'listing_types' => ['PRELOVED', 'UPCYCLE']])
            ->assertRedirect(route('admin.categories.index'));

        $this->assertSatuAudit('CATEGORY_UPDATED', $category, AuditLog::RESULT_SUCCESS, 'Kategori "Elektronik dan Gawai" berhasil diperbarui.');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: string}>
     */
    public static function aksiKategori(): array
    {
        return [
            'nonaktifkan' => ['patch', 'admin.categories.deactivate', true, 'CATEGORY_DEACTIVATED', 'Kategori "Elektronik" dinonaktifkan. Listing baru tidak dapat memakainya.'],
            'aktifkan' => ['patch', 'admin.categories.activate', false, 'CATEGORY_ACTIVATED', 'Kategori "Elektronik" diaktifkan kembali.'],
            'hapus' => ['delete', 'admin.categories.destroy', true, 'CATEGORY_DELETED', 'Kategori "Elektronik" berhasil dihapus.'],
        ];
    }

    #[DataProvider('aksiKategori')]
    public function test_aksi_kategori_tercatat_satu_kali(string $method, string $route, bool $aktif, string $action, string $reason): void
    {
        $category = Category::factory()->create(['name' => 'Elektronik', 'is_active' => $aktif]);

        $this->sebagaiAdmin()
            ->from(route('admin.categories.index'))
            ->{$method}(route($route, $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('status');

        $this->assertSatuAudit($action, $category, AuditLog::RESULT_SUCCESS, $reason);
    }

    public function test_hapus_kategori_yang_dipakai_tercatat_ditolak(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();
        Listing::factory()->create(['category_id' => $category->id]);

        $this->sebagaiAdmin()
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category))
            ->assertSessionHas('error', 'Kategori sudah dipakai listing; hanya dapat dinonaktifkan.');

        $this->assertModelExists($category);
        $this->assertSatuAudit('CATEGORY_DELETED', $category, AuditLog::RESULT_REJECTED, 'Kategori sudah dipakai listing; hanya dapat dinonaktifkan.');
    }

    public function test_hapus_kategori_yang_ditolak_foreign_key_tercatat_ditolak_di_luar_rollback(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();
        $this->buatTabelSementara('contoh_pemakaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
        });
        DB::table('contoh_pemakaian')->insert(['category_id' => $category->id]);

        $this->sebagaiAdmin()
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $category))
            ->assertSessionHas('error', 'Kategori sudah dipakai listing; hanya dapat dinonaktifkan.');

        $this->assertModelExists($category);
        $this->assertSame([ListingType::Preloved], $category->fresh()->listingTypes()->all());
        $this->assertSatuAudit('CATEGORY_DELETED', $category, AuditLog::RESULT_REJECTED, 'Kategori sudah dipakai listing; hanya dapat dinonaktifkan.');
    }

    public function test_ubah_kategori_yang_ditolak_validasi_tidak_tercatat(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved, ListingType::Upcycle)->create(['name' => 'Pakaian']);
        Listing::factory()->create(['category_id' => $category->id, 'listing_type' => ListingType::Upcycle->value]);

        $this->sebagaiAdmin()
            ->put(route('admin.categories.update', $category), ['name' => 'Pakaian Baru', 'description' => '', 'listing_types' => ['PRELOVED']])
            ->assertSessionHasErrors('listing_types');

        $this->assertSame('Pakaian', $category->fresh()->name);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_tambah_kategori_batal_bila_audit_gagal_ditulis(): void
    {
        $this->jalankanDenganAuditGagal(fn () => $this->sebagaiAdmin()
            ->withoutExceptionHandling()
            ->post(route('admin.categories.store'), ['name' => 'Elektronik', 'description' => '', 'listing_types' => ['PRELOVED']]));

        $this->assertDatabaseCount('categories', 0);
        $this->assertDatabaseCount('category_listing_types', 0);
    }

    public function test_hapus_kategori_batal_bila_audit_gagal_ditulis(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();

        $this->jalankanDenganAuditGagal(fn () => $this->sebagaiAdmin()
            ->withoutExceptionHandling()
            ->delete(route('admin.categories.destroy', $category)));

        $this->assertModelExists($category);
        $this->assertSame([ListingType::Preloved], $category->fresh()->listingTypes()->all());
    }

    public function test_hapus_kategori_dengan_audit_gagal_23000_tidak_dilaporkan_sudah_dipakai(): void
    {
        $category = Category::factory()->forTypes(ListingType::Preloved)->create();

        $this->assertGalatAudit23000($this->hapusDenganAudit23000('admin.categories.destroy', $category));
        $this->assertModelExists($category);
        $this->assertSame([ListingType::Preloved], $category->fresh()->listingTypes()->all());
    }

    // Material

    public function test_tambah_material_tercatat_satu_kali(): void
    {
        $this->sebagaiAdmin()
            ->post(route('admin.materials.store'), ['name' => 'Plastik PET', 'description' => ''])
            ->assertRedirect(route('admin.materials.index'));

        $this->assertSatuAudit('MATERIAL_CREATED', Material::sole(), AuditLog::RESULT_SUCCESS, 'Material "Plastik PET" berhasil ditambahkan.');
    }

    public function test_ubah_material_tercatat_satu_kali(): void
    {
        $material = Material::factory()->create(['name' => 'Plastik']);

        $this->sebagaiAdmin()
            ->put(route('admin.materials.update', $material), ['name' => 'Plastik PET', 'description' => 'Botol minuman.'])
            ->assertRedirect(route('admin.materials.index'));

        $this->assertSatuAudit('MATERIAL_UPDATED', $material, AuditLog::RESULT_SUCCESS, 'Material "Plastik PET" berhasil diperbarui.');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: string}>
     */
    public static function aksiMaterial(): array
    {
        return [
            'nonaktifkan' => ['patch', 'admin.materials.deactivate', true, 'MATERIAL_DEACTIVATED', 'Material "Kardus" dinonaktifkan. Listing baru tidak dapat memakainya.'],
            'aktifkan' => ['patch', 'admin.materials.activate', false, 'MATERIAL_ACTIVATED', 'Material "Kardus" diaktifkan kembali.'],
            'hapus' => ['delete', 'admin.materials.destroy', true, 'MATERIAL_DELETED', 'Material "Kardus" berhasil dihapus.'],
        ];
    }

    #[DataProvider('aksiMaterial')]
    public function test_aksi_material_tercatat_satu_kali(string $method, string $route, bool $aktif, string $action, string $reason): void
    {
        $material = Material::factory()->create(['name' => 'Kardus', 'is_active' => $aktif]);

        $this->sebagaiAdmin()
            ->from(route('admin.materials.index'))
            ->{$method}(route($route, $material))
            ->assertRedirect(route('admin.materials.index'))
            ->assertSessionHas('status');

        $this->assertSatuAudit($action, $material, AuditLog::RESULT_SUCCESS, $reason);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function pemakaiMaterial(): array
    {
        return [
            'listing' => ['listing'],
            'harga acuan' => ['harga acuan'],
        ];
    }

    #[DataProvider('pemakaiMaterial')]
    public function test_hapus_material_yang_dipakai_tercatat_ditolak(string $pemakai): void
    {
        $material = Material::factory()->create();

        if ($pemakai === 'listing') {
            Listing::factory()->create(['listing_type' => ListingType::Recyclable->value, 'material_id' => $material->id]);
        } else {
            ReferencePrice::factory()->create(['material_id' => $material->id]);
        }

        $this->sebagaiAdmin()
            ->from(route('admin.materials.index'))
            ->delete(route('admin.materials.destroy', $material))
            ->assertSessionHas('error', 'Material sudah dipakai listing atau harga acuan; hanya dapat dinonaktifkan.');

        $this->assertModelExists($material);
        $this->assertSatuAudit('MATERIAL_DELETED', $material, AuditLog::RESULT_REJECTED, 'Material sudah dipakai listing atau harga acuan; hanya dapat dinonaktifkan.');
    }

    public function test_hapus_material_yang_ditolak_foreign_key_tercatat_ditolak_di_luar_rollback(): void
    {
        $material = Material::factory()->create();
        $this->buatTabelSementara('contoh_pemakaian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('material_id')->constrained()->restrictOnDelete();
        });
        DB::table('contoh_pemakaian')->insert(['material_id' => $material->id]);

        $this->sebagaiAdmin()
            ->from(route('admin.materials.index'))
            ->delete(route('admin.materials.destroy', $material))
            ->assertSessionHas('error', 'Material sudah dipakai listing atau harga acuan; hanya dapat dinonaktifkan.');

        $this->assertModelExists($material);
        $this->assertSatuAudit('MATERIAL_DELETED', $material, AuditLog::RESULT_REJECTED, 'Material sudah dipakai listing atau harga acuan; hanya dapat dinonaktifkan.');
    }

    public function test_nonaktifkan_material_batal_bila_audit_gagal_ditulis(): void
    {
        $material = Material::factory()->create();

        $this->jalankanDenganAuditGagal(fn () => $this->sebagaiAdmin()
            ->withoutExceptionHandling()
            ->patch(route('admin.materials.deactivate', $material)));

        $this->assertTrue($material->fresh()->is_active);
    }

    public function test_hapus_material_batal_bila_audit_gagal_ditulis(): void
    {
        $material = Material::factory()->create();

        $this->jalankanDenganAuditGagal(fn () => $this->sebagaiAdmin()
            ->withoutExceptionHandling()
            ->delete(route('admin.materials.destroy', $material)));

        $this->assertModelExists($material);
    }

    public function test_hapus_material_dengan_audit_gagal_23000_tidak_dilaporkan_sudah_dipakai(): void
    {
        $material = Material::factory()->create();

        $this->assertGalatAudit23000($this->hapusDenganAudit23000('admin.materials.destroy', $material));
        $this->assertModelExists($material);
    }

    // Nonaktifkan dan aktifkan (kategori dan material)

    /**
     * @return array<string, array{0: class-string<Model>, 1: string, 2: class-string, 3: string, 4: bool}>
     */
    public static function aksiStatus(): array
    {
        return [
            'nonaktifkan kategori' => [Category::class, 'admin.categories.deactivate', CategoryService::class, 'deactivate', false],
            'aktifkan kategori' => [Category::class, 'admin.categories.activate', CategoryService::class, 'activate', true],
            'nonaktifkan material' => [Material::class, 'admin.materials.deactivate', MaterialService::class, 'deactivate', false],
            'aktifkan material' => [Material::class, 'admin.materials.activate', MaterialService::class, 'activate', true],
        ];
    }

    /**
     * @param  class-string<Category|Material>  $model
     */
    #[DataProvider('aksiStatus')]
    public function test_aksi_status_yang_diulang_hanya_tercatat_sekali(string $model, string $route, string $service, string $method, bool $tujuan): void
    {
        $data = $model::factory()->create(['is_active' => ! $tujuan]);

        foreach ([1, 2] as $percobaan) {
            $this->sebagaiAdmin()
                ->patch(route($route, $data))
                ->assertSessionHas('status');
        }

        $this->assertSame($tujuan, $data->fresh()->is_active);
        $this->assertSame(1, AuditLog::count());
    }

    /**
     * @param  class-string<Category|Material>  $model
     * @param  class-string<CategoryService|MaterialService>  $service
     */
    #[DataProvider('aksiStatus')]
    public function test_model_pemanggil_memuat_status_terbaru_walau_tidak_ada_yang_diubah(string $model, string $route, string $service, string $method, bool $tujuan): void
    {
        $this->actingAs($this->admin);
        $usang = $model::factory()->create(['is_active' => ! $tujuan]);
        // Tab lain sudah mengubah statusnya; $usang masih memuat status lama.
        $model::query()->whereKey($usang->getKey())->update(['is_active' => $tujuan]);

        app($service)->{$method}($usang);

        $this->assertSame($tujuan, $usang->is_active);
        $this->assertFalse($usang->isDirty());
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // Halaman Log Audit

    public function test_log_audit_menampilkan_label_dan_filter_target_data_master(): void
    {
        $this->sebagaiAdmin()->post(route('admin.categories.store'), ['name' => 'Elektronik', 'description' => '', 'listing_types' => ['PRELOVED']]);
        $this->sebagaiAdmin()->post(route('admin.materials.store'), ['name' => 'Plastik PET', 'description' => '']);

        // Pesan flash dari penyimpanan di atas berisi teks yang sama dengan alasan audit.
        $this->flushSession();

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['target' => 'category']))
            ->assertOk()
            ->assertSee('Penambahan Kategori')
            ->assertSee('Kategori "Elektronik" berhasil ditambahkan.')
            ->assertDontSee('Material "Plastik PET" berhasil ditambahkan.');

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs.index', ['target' => 'material']))
            ->assertOk()
            ->assertSee('Penambahan Material')
            ->assertSee('Material "Plastik PET" berhasil ditambahkan.')
            ->assertDontSee('Kategori "Elektronik" berhasil ditambahkan.');
    }
}
