<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Admin\Concerns\ListsMasterData;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\UserStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function suspend(Request $request, User $user): RedirectResponse
    {
        return $this->changeStatus($request, $user, UserStatus::Suspended);
    }

    public function activate(Request $request, User $user): RedirectResponse
    {
        return $this->changeStatus($request, $user, UserStatus::Active);
    }

    private function changeStatus(Request $request, User $user, UserStatus $status): RedirectResponse
    {
        session()->flash('selected_user_id', $user->id);
        $action = $status === UserStatus::Suspended ? 'penangguhan' : 'pengaktifan';
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'reason.required' => "Alasan {$action} akun wajib diisi.",
            'reason.min' => "Alasan {$action} minimal 5 karakter.",
            'reason.max' => "Alasan {$action} maksimal 500 karakter.",
        ]);

        $error = (new UserStatusService($request))->change($user, $status, $validated['reason']);
        if ($error !== null) {
            return back()->with('error', $error);
        }

        $result = $status === UserStatus::Suspended ? 'ditangguhkan' : 'diaktifkan kembali';

        return back()->with('success', "Akun pengguna {$user->name} berhasil {$result}.");
    }
}
