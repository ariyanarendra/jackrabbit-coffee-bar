<?php

namespace App\Console\Commands;

use App\Messaging\PesananDikonfirmasiPublisher;
use App\Models\Outbox;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

class RelayOutbox extends Command
{
    protected $signature = 'outbox:relay
                            {--terus : Jalankan relay terus-menerus}
                            {--jeda=2 : Detik antarputaran}';

    protected $description = 'Terbitkan pesan outbox yang belum terkirim ke RabbitMQ';

    public function handle(PesananDikonfirmasiPublisher $publisher): int
    {
        $terus = (bool) $this->option('terus');
        $jeda = filter_var($this->option('jeda'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($jeda === false) {
            $this->error('Opsi --jeda harus berupa bilangan bulat positif.');

            return self::INVALID;
        }

        do {
            $terkirim = 0;

            try {
                while ($terkirim < 100 && $this->kirimPesanBerikutnya($publisher)) {
                    $terkirim++;
                }
            } catch (Throwable $exception) {
                $this->warn("Gagal menerbitkan pesan outbox: {$exception->getMessage()}");
            }

            if ($terkirim > 0) {
                $this->info("{$terkirim} pesan terkirim.");
            }

            if ($terus) {
                Sleep::for($jeda)->seconds();
            }
        } while ($terus);

        return self::SUCCESS;
    }

    private function kirimPesanBerikutnya(PesananDikonfirmasiPublisher $publisher): bool
    {
        return DB::transaction(function () use ($publisher): bool {
            $pesan = Outbox::query()
                ->whereNull('dikirim_pada')
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($pesan === null) {
                return false;
            }

            $publisher->publish($pesan);

            // Jika proses berhenti setelah broker mengonfirmasi, percobaan ulang memakai ID yang sama.
            $pesan->update(['dikirim_pada' => now()]);

            return true;
        });
    }
}
