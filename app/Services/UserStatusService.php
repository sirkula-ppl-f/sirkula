<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\RequestId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UserStatusService
{
    public function __construct(private readonly Request $request) {}

    /** Kembalikan alasan penolakan, atau null jika perubahan dan audit berhasil. */
    public function change(User $user, UserStatus $status, string $reason): ?string
    {
        return DB::transaction(function () use ($user, $status, $reason): ?string {
            $target = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $error = $this->rejectionReason($target, $status);

            if ($error === null) {
                $target->forceFill(['status' => $status])->save();
                if ($status === UserStatus::Suspended) {
                    $target->revokeAllSessions();
                }
            }

            $this->recordAudit($target, $status, [
                'result' => $error === null ? AuditLog::RESULT_SUCCESS : AuditLog::RESULT_REJECTED,
                'reason' => $error ?? $reason,
            ]);

            return $error;
        });
    }

    private function rejectionReason(User $target, UserStatus $status): ?string
    {
        if ($status === UserStatus::Active) {
            return $target->status === $status ? 'Akun pengguna ini sudah berstatus aktif.' : null;
        }

        if ($target->is($this->request->user())) {
            return 'Anda tidak dapat menangguhkan akun Anda sendiri.';
        }

        if ($target->status === UserStatus::Suspended) {
            return 'Akun pengguna ini sudah dalam status ditangguhkan.';
        }

        if ($target->isAdmin() && $this->isLastActiveAdmin($target)) {
            return 'Tidak dapat menangguhkan admin aktif terakhir di sistem.';
        }

        return null;
    }

    private function isLastActiveAdmin(User $target): bool
    {
        $ids = User::query()
            ->where('role', UserRole::Admin)
            ->where('status', UserStatus::Active)
            ->lockForUpdate()
            ->pluck('id');

        return $ids->count() === 1 && $ids->contains($target->getKey());
    }

    /** @param array{result: string, reason: string} $outcome */
    private function recordAudit(User $target, UserStatus $status, array $outcome): void
    {
        AuditLog::create([
            'user_id' => $this->request->user()->id,
            'action' => $status === UserStatus::Suspended ? 'USER_SUSPENDED' : 'USER_ACTIVATED',
            'entity_type' => User::class,
            'entity_id' => $target->getKey(),
            'request_id' => RequestId::for($this->request),
            'ip_address' => $this->request->ip(),
            'user_agent' => $this->request->userAgent(),
            'created_at' => now(),
            ...$outcome,
        ]);
    }
}
