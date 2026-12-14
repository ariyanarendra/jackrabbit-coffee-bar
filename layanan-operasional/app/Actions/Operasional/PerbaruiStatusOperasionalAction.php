<?php

namespace App\Actions\Operasional;

use App\Exceptions\PerubahanStatusOperasionalTidakValidException;
use App\Models\PesananOperasional;
use Illuminate\Support\Facades\DB;

class PerbaruiStatusOperasionalAction
{
    public function handle(
        string $kode,
        string $statusTujuan,
        string $pelaku,
        ?string $kanal = null,
    ): PesananOperasional {
        return DB::transaction(function () use (
            $kode,
            $statusTujuan,
            $pelaku,
            $kanal,
        ): PesananOperasional {
            $pesanan = PesananOperasional::query()
                ->where('kode_pesanan', $kode)
                ->when($kanal !== null, fn ($query) => $query->where('kanal', $kanal))
                ->lockForUpdate()
                ->firstOrFail();

            if ($pesanan->status_operasional === $statusTujuan) {
                return $pesanan;
            }

            $urutanStatus = [
                'menunggu_diproses',
                'sedang_diproses',
                'siap_diambil',
                'selesai',
            ];

            $posisiSaatIni = array_search(
                $pesanan->status_operasional,
                $urutanStatus,
                true,
            );

            $posisiTujuan = array_search(
                $statusTujuan,
                $urutanStatus,
                true,
            );

            if (
                $posisiSaatIni === false
                || $posisiTujuan === false
                || $posisiTujuan !== $posisiSaatIni + 1
            ) {
                throw new PerubahanStatusOperasionalTidakValidException(
                    kodePesanan: $pesanan->kode_pesanan,
                    statusSaatIni: $pesanan->status_operasional,
                    statusTujuan: $statusTujuan,
                );
            }

            $statusSebelum = $pesanan->status_operasional;
            $pesanan->update([
                'status_operasional' => $statusTujuan,
            ]);

            DB::table('riwayat_status_operasional')->insert([
                'pesanan_operasional_id' => $pesanan->id,
                'status_sebelum' => $statusSebelum,
                'status_sesudah' => $statusTujuan,
                'pelaku' => $pelaku,
                'waktu' => now(),
            ]);

            return $pesanan->refresh();
        }, 3);
    }
}
