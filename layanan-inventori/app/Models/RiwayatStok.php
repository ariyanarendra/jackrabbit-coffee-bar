<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiwayatStok extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'riwayat_stok';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'menu_id',
        'kode_pesanan',
        'restok_id',
        'perubahan',
        'alasan',
        'stok_sesudah',
        'oleh',
        'sub',
        'klien',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'perubahan' => 'integer',
            'stok_sesudah' => 'integer',
        ];
    }
}
