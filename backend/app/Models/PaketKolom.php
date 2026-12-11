<?php

namespace App\Models;

use Database\Factories\PaketKolomFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// Kolom Master Kolom yang boleh diterima satu akses divisi (FR-030). Tidak dibagikan antardivisi.
class PaketKolom extends Model
{
    /** @use HasFactory<PaketKolomFactory> */
    use HasFactory, HasUuids;

    protected $table = 'paket_kolom';

    protected $fillable = ['dibuat_oleh'];

    // created_at pivot diisi default database, jadi tidak memakai withTimestamps()
    public function kolom(): BelongsToMany
    {
        return $this->belongsToMany(MasterKolom::class, 'paket_kolom_isi', 'paket_kolom_id', 'master_kolom_id')
            // FR-131: kolom yang dikirim tersamar
            ->withPivot('samarkan');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /**
     * @param  iterable<int, int>  $kolomIds
     * @param  iterable<int, int>  $samarkanIds  bagian dari $kolomIds yang dikirim tersamar
     */
    public static function buatPaket(iterable $kolomIds, ?int $dibuatOleh, iterable $samarkanIds = []): self
    {
        $paket = self::create(['dibuat_oleh' => $dibuatOleh]);
        $paket->kolom()->attach(self::isiPivot($kolomIds, $samarkanIds));

        return $paket;
    }

    /** @return array<int, array{samarkan: bool}> id kolom → atribut pivot */
    public static function isiPivot(iterable $kolomIds, iterable $samarkanIds = []): array
    {
        $samar = collect($samarkanIds)->map(fn ($id) => (int) $id)->flip();

        return collect($kolomIds)->mapWithKeys(fn ($id) => [(int) $id => ['samarkan' => $samar->has((int) $id)]])->all();
    }

    // Untuk withCount(): jumlah kolom aktif, yaitu jumlah field yang ditampilkan
    public static function hitunganKolom(): array
    {
        return ['kolom as jumlah_kolom' => fn ($query) => $query->where('is_active', true)];
    }
}
