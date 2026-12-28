<?php

namespace Tests\Unit\Models;

use App\Exceptions\AuditLogImmutableException;
use App\Models\AuditLog;
use App\Models\Hub;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_log_audit_tidak_dapat_diubah_lewat_model(): void
    {
        $admin = User::factory()->admin()->create();
        $log = AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'USER_SUSPENDED',
            'entity_type' => User::class,
            'entity_id' => 99,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-immutable-001',
            'reason' => 'Alasan asli yang tidak boleh diubah.',
            'created_at' => now(),
        ]);

        try {
            $log->update(['reason' => 'Alasan palsu']);
            $this->fail('AuditLog seharusnya tidak dapat diubah.');
        } catch (AuditLogImmutableException $e) {
            $this->assertSame('Log audit bersifat tetap dan tidak dapat diubah.', $e->getMessage());
        }

        $this->assertSame('Alasan asli yang tidak boleh diubah.', $log->fresh()->reason);
    }

    public function test_log_audit_tidak_dapat_dihapus_lewat_model(): void
    {
        $admin = User::factory()->admin()->create();
        $log = AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'USER_ACTIVATED',
            'entity_type' => User::class,
            'entity_id' => 100,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => 'req-immutable-002',
            'reason' => 'Catatan tetap.',
            'created_at' => now(),
        ]);

        try {
            $log->delete();
            $this->fail('AuditLog seharusnya tidak dapat dihapus.');
        } catch (AuditLogImmutableException $e) {
            $this->assertSame('Log audit bersifat tetap dan tidak dapat dihapus.', $e->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }

    public function test_label_aksi_entitas_dan_hasil_diformat_dengan_benar(): void
    {
        $log = new AuditLog([
            'action' => 'LISTING_DEACTIVATED',
            'entity_type' => Listing::class,
            'result' => AuditLog::RESULT_REJECTED,
        ]);

        $this->assertSame('Penonaktifan Listing', $log->actionLabel());
        $this->assertSame('Listing', $log->entityLabel());
        $this->assertSame('Ditolak', $log->resultLabel());

        $hubLog = new AuditLog([
            'action' => 'HUB_CREATED',
            'entity_type' => Hub::class,
            'result' => AuditLog::RESULT_SUCCESS,
        ]);

        $this->assertSame('Pembuatan Hub', $hubLog->actionLabel());
        $this->assertSame('Hub', $hubLog->entityLabel());
        $this->assertSame('Berhasil', $hubLog->resultLabel());
    }
}
