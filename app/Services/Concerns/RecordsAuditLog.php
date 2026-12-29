<?php

namespace App\Services\Concerns;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\RequestId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Catat satu baris audit_logs (FR-021) untuk aksi admin di service (data master, harga acuan).
 *
 * Panggil di DB::transaction yang sama dengan perubahan datanya. Hasil REJECTED untuk perubahan
 * yang batal ditulis di luar transaksi itu supaya tidak ikut di-rollback.
 */
trait RecordsAuditLog
{
    /**
     * Aktor bawaan adalah pengguna yang sedang login. Bila tidak ada aktor (misalnya service dipanggil
     * langsung dari tes atau perintah artisan), tidak ada yang dicatat, sama seperti HubService.
     */
    protected function audit(
        string $action,
        Model $target,
        string $reason,
        string $result = AuditLog::RESULT_SUCCESS,
        ?User $actor = null,
    ): void {
        $actor ??= Auth::user();

        if ($actor === null) {
            return;
        }

        $request = request();

        AuditLog::create([
            'user_id' => $actor->getKey(),
            'action' => $action,
            'entity_type' => $target::class,
            'entity_id' => $target->getKey(),
            'result' => $result,
            'request_id' => RequestId::for($request),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
