<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Admin\Concerns\ListsMasterData;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\RequestId;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UserController extends Controller
{
    use ListsMasterData;

    /**
     * Menampilkan daftar pengguna dengan filter dan pencarian sederhana.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $query = User::query();

        // 1. Fitur pencarian nama atau email (FR-004), aman terhadap input array & wildcard LIKE
        $rawSearch = $request->query('search');
        $search = is_string($rawSearch) ? trim($rawSearch) : '';

        if ($search !== '') {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);

            $query->where(function ($q) use ($escaped) {
                $q->whereRaw("name LIKE ? ESCAPE '!'", ["%{$escaped}%"])
                    ->orWhereRaw("email LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
            });
        }

        // 2. Filter berdasarkan status akun (ACTIVE / SUSPENDED), abaikan nilai yang tidak valid
        $rawStatus = $request->query('status');
        $status = is_string($rawStatus) ? UserStatus::tryFrom($rawStatus) : null;

        if ($status !== null) {
            $query->where('status', $status);
        }

        // Ambil data dengan pagination (10 user per halaman)
        $users = $query->latest()->paginate(10)->withQueryString();

        if ($redirect = $this->redirectIfPageEmpty($request, $users)) {
            return $redirect;
        }

        $activeAdminCount = User::query()
            ->where('role', UserRole::Admin)
            ->where('status', UserStatus::Active)
            ->count();

        return view('admin.users.index', compact('users', 'activeAdminCount'));
    }

    /**
     * Menangguhkan (suspend) akun pengguna (FR-004).
     */
    public function suspend(Request $request, User $user): RedirectResponse
    {
        // 1. Validasi input: alasan penangguhan wajib diisi
        session()->flash('selected_user_id', $user->id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan penangguhan akun wajib diisi.',
            'reason.min' => 'Alasan penangguhan minimal 5 karakter.',
            'reason.max' => 'Alasan penangguhan maksimal 500 karakter.',
        ]);

        // 2. Guard: Admin tidak boleh men-suspend dirinya sendiri
        if ($user->id === $request->user()->id) {
            $reason = 'Anda tidak dapat menangguhkan akun Anda sendiri.';
            $this->recordAudit($request, 'USER_SUSPENDED', $user->id, AuditLog::RESULT_REJECTED, $reason);

            return back()->with('error', $reason);
        }

        // 3. Guard & eksekusi atomik dengan lock untuk mencegah race condition (FR-004, FR-021)
        $error = DB::transaction(function () use ($request, $user, $validated): ?string {
            $lockedTarget = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Guard: Tidak boleh men-suspend Admin aktif terakhir di sistem (FR-004)
            if ($lockedTarget->isAdmin()) {
                $activeAdminIds = User::query()
                    ->where('role', UserRole::Admin)
                    ->where('status', UserStatus::Active)
                    ->lockForUpdate()
                    ->pluck('id');

                if ($activeAdminIds->count() <= 1 && $activeAdminIds->contains($lockedTarget->id)) {
                    return 'Tidak dapat menangguhkan admin aktif terakhir di sistem.';
                }
            }

            // Cek jika akun sudah dalam keadaan ditangguhkan
            if ($lockedTarget->status === UserStatus::Suspended) {
                return 'Akun pengguna ini sudah dalam status ditangguhkan.';
            }

            // Ubah status akun menjadi SUSPENDED
            $lockedTarget->forceFill(['status' => UserStatus::Suspended])->save();

            // Cabut seluruh sesi aktif user seketika di semua perangkat (FR-004)
            $lockedTarget->revokeAllSessions();

            // Catat ke audit log (FR-021)
            $this->recordAudit($request, 'USER_SUSPENDED', $lockedTarget->id, AuditLog::RESULT_SUCCESS, $validated['reason']);

            return null;
        });

        if ($error !== null) {
            $this->recordAudit($request, 'USER_SUSPENDED', $user->id, AuditLog::RESULT_REJECTED, $error);

            return back()->with('error', $error);
        }

        return back()->with('success', "Akun pengguna {$user->name} berhasil ditangguhkan.");
    }

    /**
     * Mengaktifkan kembali akun pengguna yang ditangguhkan (FR-004).
     */
    public function activate(Request $request, User $user): RedirectResponse
    {
        session()->flash('selected_user_id', $user->id);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => 'Alasan pengaktifan akun wajib diisi.',
            'reason.min' => 'Alasan pengaktifan minimal 5 karakter.',
            'reason.max' => 'Alasan pengaktifan maksimal 500 karakter.',
        ]);

        $error = DB::transaction(function () use ($request, $user, $validated): ?string {
            $lockedTarget = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Cek jika akun sudah berstatus aktif
            if ($lockedTarget->status === UserStatus::Active) {
                return 'Akun pengguna ini sudah berstatus aktif.';
            }

            // Ubah status akun kembali menjadi ACTIVE
            $lockedTarget->forceFill(['status' => UserStatus::Active])->save();

            // Catat pengaktifan ke audit log (FR-021)
            $this->recordAudit($request, 'USER_ACTIVATED', $lockedTarget->id, AuditLog::RESULT_SUCCESS, $validated['reason']);

            return null;
        });

        if ($error !== null) {
            $this->recordAudit($request, 'USER_ACTIVATED', $user->id, AuditLog::RESULT_REJECTED, $error);

            return back()->with('error', $error);
        }

        return back()->with('success', "Akun pengguna {$user->name} berhasil diaktifkan kembali.");
    }

    /**
     * Mencatat aksi sensitif pengelolaan akun ke tabel audit_logs beserta request_id (FR-021).
     */
    private function recordAudit(Request $request, string $action, int $targetUserId, string $result, string $reason): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => User::class,
            'entity_id' => $targetUserId,
            'result' => $result,
            'request_id' => RequestId::for($request),
            'reason' => $reason,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);
    }
}
