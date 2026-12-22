<?php

namespace App\Models;

use App\Enums\ListingType;
use Database\Factories\StorefrontFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Etalase UMKM/pengrajin upcycle (FR-009). Satu etalase per akun.
 */
class Storefront extends Model
{
    /** @use HasFactory<StorefrontFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'name', 'slug', 'story', 'region_id'];

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return HasMany<Listing, $this> */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Produk upcycle milik etalase ini yang boleh tampil publik: disetujui hub, aktif,
     * bersetok, tidak dinonaktifkan admin (aturan sama dengan katalog).
     *
     * @return HasMany<Listing, $this>
     */
    public function publicListings(): HasMany
    {
        return $this->listings()
            ->where('listing_type', ListingType::Upcycle->value)
            ->purchasable();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
