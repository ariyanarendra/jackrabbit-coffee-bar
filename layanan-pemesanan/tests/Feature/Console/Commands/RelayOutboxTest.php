<?php

namespace Tests\Feature\Console\Commands;

use App\Messaging\PesananDikonfirmasiPublisher;
use App\Models\Outbox;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class RelayOutboxTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_relay_menandai_pesan_setelah_publish_dan_melewati_pesan_terkirim(): void
    {
        $tertunda = Outbox::factory()->create();
        Outbox::factory()->create(['dikirim_pada' => now()]);

        $this->mock(PesananDikonfirmasiPublisher::class, function (MockInterface $mock) use ($tertunda): void {
            $mock->shouldReceive('publish')
                ->once()
                ->withArgs(function (Outbox $pesan) use ($tertunda): bool {
                    return $pesan->is($tertunda) && $pesan->dikirim_pada === null;
                });
        });

        $this->artisan('outbox:relay')->assertSuccessful();
        $this->artisan('outbox:relay')->assertSuccessful();

        $this->assertNotNull($tertunda->fresh()->dikirim_pada);
    }

    public function test_relay_mencoba_ulang_dengan_id_yang_sama_dan_menjaga_urutan(): void
    {
        $pertama = Outbox::factory()->create()->refresh();
        $kedua = Outbox::factory()->create();

        $this->mock(PesananDikonfirmasiPublisher::class, function (MockInterface $mock) use ($pertama): void {
            $mock->shouldReceive('publish')
                ->withArgs(fn (Outbox $pesan): bool => $pesan->message_id === $pertama->message_id && $pesan->payload === $pertama->payload)
                ->once()->andThrow(new RuntimeException('Broker tidak tersedia.'));
        });

        $this->artisan('outbox:relay')
            ->expectsOutput('Gagal menerbitkan pesan outbox: Broker tidak tersedia.')
            ->assertSuccessful();
        $this->assertSame(2, Outbox::query()->whereNull('dikirim_pada')->count());

        $this->mock(PesananDikonfirmasiPublisher::class, function (MockInterface $mock) use ($pertama, $kedua): void {
            $mock->shouldReceive('publish')
                ->withArgs(fn (Outbox $pesan): bool => $pesan->message_id === $pertama->message_id && $pesan->payload === $pertama->payload)
                ->once()->ordered();
            $mock->shouldReceive('publish')
                ->withArgs(fn (Outbox $pesan): bool => $pesan->message_id === $kedua->message_id)
                ->once()->ordered();
        });

        $this->artisan('outbox:relay')->expectsOutput('2 pesan terkirim.')->assertSuccessful();
        $this->assertSame(0, Outbox::query()->whereNull('dikirim_pada')->count());
    }
}
