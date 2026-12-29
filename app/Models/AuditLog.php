<?php

namespace App\Models;

use App\Exceptions\AuditLogImmutableException;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    use HasFactory;

    public const RESULT_SUCCESS = 'SUCCESS';

    public const RESULT_REJECTED = 'REJECTED';

    /**
     * Pemetaan aksi audit yang dikenal ke label Bahasa Indonesia.
     *
     * @var array<string, string>
     */
    public const ACTION_LABELS = [
        'USER_SUSPENDED' => 'Penangguhan Akun',
        'USER_ACTIVATED' => 'Pengaktifan Akun',
        'LISTING_DEACTIVATED' => 'Penonaktifan Listing',
        'LISTING_RESTORED' => 'Pemulihan Listing',
        'HUB_CREATED' => 'Pembuatan Hub',
        'HUB_UPDATED' => 'Pembaruan Hub',
        'HUB_ARCHIVED' => 'Pengarsipan Hub',
        'HUB_MANAGER_ASSIGNED' => 'Penugasan Pengelola Hub',
        'HUB_MANAGER_DEACTIVATED' => 'Penonaktifan Pengelola Hub',
        'CATEGORY_CREATED' => 'Penambahan Kategori',
        'CATEGORY_UPDATED' => 'Pembaruan Kategori',
        'CATEGORY_DEACTIVATED' => 'Penonaktifan Kategori',
        'CATEGORY_ACTIVATED' => 'Pengaktifan Kategori',
        'CATEGORY_DELETED' => 'Penghapusan Kategori',
        'MATERIAL_CREATED' => 'Penambahan Material',
        'MATERIAL_UPDATED' => 'Pembaruan Material',
        'MATERIAL_DEACTIVATED' => 'Penonaktifan Material',
        'MATERIAL_ACTIVATED' => 'Pengaktifan Material',
        'MATERIAL_DELETED' => 'Penghapusan Material',
        'REFERENCE_PRICE_PUBLISHED' => 'Penerbitan Harga Acuan',
    ];

    /**
     * Pemetaan kunci filter target ke class entity_type dan label Bahasa Indonesia.
     *
     * @var array<string, array{class: class-string, label: string}>
     */
    public const ENTITY_TARGETS = [
        'user' => ['class' => User::class, 'label' => 'Pengguna'],
        'listing' => ['class' => Listing::class, 'label' => 'Listing'],
        'hub' => ['class' => Hub::class, 'label' => 'Hub'],
        'hub_manager' => ['class' => HubManager::class, 'label' => 'Pengelola Hub'],
        'order' => ['class' => Order::class, 'label' => 'Pesanan'],
        'payment' => ['class' => Payment::class, 'label' => 'Pembayaran'],
        'category' => ['class' => Category::class, 'label' => 'Kategori'],
        'material' => ['class' => Material::class, 'label' => 'Material'],
        'reference_price' => ['class' => ReferencePrice::class, 'label' => 'Harga Acuan'],
    ];

    /**
     * Karena tabel audit_logs hanya punya created_at (tanpa updated_at),
     * kita matikan timestamps bawaan Laravel.
     */
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'action',
        'entity_type',
        'entity_id',
        'result',
        'request_id',
        'reason',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw AuditLogImmutableException::update());
        static::deleting(fn () => throw AuditLogImmutableException::delete());
    }

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Relasi ke model User (siapa admin/user yang melakukan aksi).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function entityLabel(): string
    {
        foreach (self::ENTITY_TARGETS as $target) {
            if ($target['class'] === $this->entity_type) {
                return $target['label'];
            }
        }

        return class_basename($this->entity_type);
    }

    public function resultLabel(): string
    {
        return match ($this->result) {
            self::RESULT_SUCCESS => 'Berhasil',
            self::RESULT_REJECTED => 'Ditolak',
            default => $this->result,
        };
    }
}
