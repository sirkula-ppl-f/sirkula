<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'region_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Etalase milik warga (satu etalase per akun, FR-009).
     *
     * @return HasOne<Storefront, $this>
     */
    public function storefront(): HasOne
    {
        return $this->hasOne(Storefront::class);
    }

    /**
     * Penugasan pengguna sebagai pengelola Hub.
     * Digunakan oleh PBI-01 dan SP-26.
     */
    public function hubAssignments(): HasMany
    {
        return $this->hasMany(HubManager::class);
    }

    /**
     * Pengajuan dan keanggotaan pengguna pada Hub komunitas.
     */
    public function hubMemberships(): HasMany
    {
        return $this->hasMany(HubMembership::class);
    }

    /**
     * Listing milik pengguna.
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Nilai default model, disamakan dengan default kolom di database.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => UserRole::Warga->value,
        'status' => UserStatus::Active->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * Simpan email dalam huruf kecil tanpa spasi di awal/akhir.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn (string $value) => Str::lower(trim($value)),
        );
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /**
     * Role akun sama dengan $role (enum UserRole atau nilainya, misalnya 'ADMIN').
     */
    public function hasRole(string|UserRole $role): bool
    {
        $value = $role instanceof UserRole ? $role->value : $role;

        return $this->role?->value === $value;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function region()
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function cartItems()
    {
        return $this->hasMany(CartItem::class);
    }

    /**
     * Cabut semua sesi login user ini di semua perangkat.
     *
     * Menghapus baris tabel sesi milik user dan mengganti remember_token agar
     * cookie "ingat saya" lama tidak berlaku. Hanya efektif bila SESSION_DRIVER=database.
     *
     * Dipakai setelah reset kata sandi, dan wajib dipanggil oleh alur suspend PBI-19 (FR-004).
     * Alasan penangguhan, last-admin guard, dan audit (FR-021) tetap tanggung jawab PBI-19.
     */
    public function revokeAllSessions(): void
    {
        DB::table(config('session.table', 'sessions'))
            ->where('user_id', $this->getKey())
            ->delete();

        $this->forceFill(['remember_token' => Str::random(60)])->save();
    }

    /**
     * Relasi ke audit logs (aksi audit yang dilakukan oleh user/admin ini).
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    /**
     * Pesanan yang dibuat user ini sebagai pembeli.
     *
     * @return HasMany<Order, $this>
     */
    public function buyerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    /**
     * Pesanan yang diterima user ini sebagai penjual.
     *
     * @return HasMany<Order, $this>
     */
    public function sellerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'seller_id');
    }
}
