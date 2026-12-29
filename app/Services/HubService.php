<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Hub;
use App\Models\HubManager;
use App\Models\User;
use App\Notifications\HubManagerAssignedNotification;
use App\Support\NotificationSender;
use App\Support\RequestId;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HubService
{
    public function paginate(array $filters = []): LengthAwarePaginator
    {
        $query = Hub::query()->with('region');

        $search = $filters['search'] ?? '';

        if (is_string($search) && $search !== '') {
            $escaped = str_replace(
                ['!', '%', '_'],
                ['!!', '!%', '!_'],
                $search
            );

            $query->whereRaw(
                "name LIKE ? ESCAPE '!'",
                ["%{$escaped}%"]
            );
        }

        $status = $filters['status'] ?? '';

        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        return $query
            ->latest()
            ->paginate(10)
            ->withQueryString();
    }

    public function create(array $data): Hub
    {
        return DB::transaction(function () use ($data) {
            $hub = Hub::create([
                ...$data,
                'status' => 'ACTIVE',
            ]);

            $this->audit('HUB_CREATED', Hub::class, $hub->id, "Menambahkan hub {$hub->name}.");

            return $hub;
        });
    }

    public function update(Hub $hub, array $data): Hub
    {
        return DB::transaction(function () use ($hub, $data) {
            $lockedHub = Hub::query()
                ->whereKey($hub->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedHub->status !== 'ACTIVE') {
                throw ValidationException::withMessages([
                    'hub' => 'Hub yang sudah diarsipkan tidak dapat diubah.',
                ]);
            }

            $lockedHub->update($data);

            $this->audit('HUB_UPDATED', Hub::class, $lockedHub->id, "Memperbarui hub {$lockedHub->name}.");

            return $lockedHub->refresh();
        });
    }

    public function archive(Hub $hub): void
    {
        DB::transaction(function () use ($hub) {
            $lockedHub = Hub::query()
                ->whereKey($hub->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedHub->status === 'ARCHIVED') {
                return;
            }

            $lockedHub->update([
                'status' => 'ARCHIVED',
            ]);

            $lockedHub->managers()
                ->where('assignment_status', 'ACTIVE')
                ->update([
                    'assignment_status' => 'INACTIVE',
                    'deactivated_at' => now(),
                ]);

            $this->audit('HUB_ARCHIVED', Hub::class, $lockedHub->id, "Mengarsipkan hub {$lockedHub->name}.");
        });
    }

    public function assignManager(Hub $hub, int $userId): void
    {
        DB::transaction(function () use ($hub, $userId) {
            $lockedHub = Hub::query()
                ->whereKey($hub->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedHub->status !== 'ACTIVE') {
                throw ValidationException::withMessages([
                    'hub' => 'Hub yang diarsipkan tidak dapat menerima pengelola.',
                ]);
            }

            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $user->isActive()) {
                throw ValidationException::withMessages([
                    'user_id' => 'Pengguna harus berstatus aktif.',
                ]);
            }

            if ($user->isAdmin()) {
                throw ValidationException::withMessages([
                    'user_id' => 'Hanya akun warga aktif yang dapat ditugaskan sebagai pengelola Hub.',
                ]);
            }

            $assignment = HubManager::query()
                ->where('hub_id', $lockedHub->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($assignment?->assignment_status === 'ACTIVE') {
                throw ValidationException::withMessages([
                    'user_id' => 'Pengguna sudah menjadi pengelola Hub ini.',
                ]);
            }

            if ($assignment) {
                $assignment->update([
                    'assignment_status' => 'ACTIVE',
                    'assigned_at' => now(),
                    'deactivated_at' => null,
                ]);
            } else {
                $assignment = HubManager::create([
                    'hub_id' => $lockedHub->id,
                    'user_id' => $user->id,
                    'assignment_status' => 'ACTIVE',
                    'assigned_at' => now(),
                ]);
            }

            $this->audit(
                'HUB_MANAGER_ASSIGNED',
                HubManager::class,
                $assignment->id,
                "Menugaskan {$user->name} sebagai pengelola hub {$lockedHub->name}.",
            );

            NotificationSender::send(
                $user,
                new HubManagerAssignedNotification($lockedHub, (string) Str::uuid()),
            );
        });
    }

    public function deactivateManager(
        Hub $hub,
        HubManager $manager
    ): bool {
        return DB::transaction(function () use ($hub, $manager) {
            $lockedHub = Hub::query()
                ->whereKey($hub->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedManager = HubManager::query()
                ->with('user:id,name')
                ->whereKey($manager->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedManager->hub_id !== $lockedHub->id) {
                abort(404);
            }

            if ($lockedManager->assignment_status !== 'ACTIVE') {
                return false;
            }

            $lockedManager->update([
                'assignment_status' => 'INACTIVE',
                'deactivated_at' => now(),
            ]);

            $this->audit(
                'HUB_MANAGER_DEACTIVATED',
                HubManager::class,
                $lockedManager->id,
                'Menonaktifkan pengelola '.($lockedManager->user?->name ?? '#'.$lockedManager->user_id)." pada hub {$lockedHub->name}.",
            );

            return true;
        });
    }

    private function audit(string $action, string $entityType, int $entityId, string $reason): void
    {
        $actorId = Auth::id();

        if ($actorId === null) {
            return;
        }

        $request = request();

        AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'result' => AuditLog::RESULT_SUCCESS,
            'request_id' => RequestId::for($request),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
