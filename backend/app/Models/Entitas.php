<?php

namespace App\Models;

use Database\Factories\EntitasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Entitas extends Model
{
    /** @use HasFactory<EntitasFactory> */
    use HasFactory, HasUuids;

    protected $table = 'entitas';

    protected $fillable = ['nama'];

    public function divisi(): HasMany
    {
        return $this->hasMany(Divisi::class);
    }
}
