<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ListingImage extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function getUrlAttribute(): string
    {
        return str_starts_with($this->path_foto, 'images/')
            ? asset($this->path_foto)
            : Storage::url($this->path_foto);
    }

    public function listing()
    {
        return $this->belongsTo(Listing::class);
    }
}
