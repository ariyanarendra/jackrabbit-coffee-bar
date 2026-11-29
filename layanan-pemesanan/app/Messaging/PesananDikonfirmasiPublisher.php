<?php

namespace App\Messaging;

use App\Models\Outbox;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;

class PesananDikonfirmasiPublisher
{
    public function publish(Outbox $pesan): void
    {
        $connection = new AMQPStreamConnection(
            (string) config('services.rabbitmq.host'),
            (int) config('services.rabbitmq.port'),
            (string) config('services.rabbitmq.user'),
            (string) config('services.rabbitmq.password'),
            (string) config('services.rabbitmq.vhost'),
        );

        try {
            $channel = $connection->channel();

            try {
                $exchange = (string) config('services.rabbitmq.exchange');
                $channel->exchange_declare($exchange, 'topic', false, true, false);

                $diterima = false;
                $dikembalikan = false;

                $channel->set_ack_handler(function () use (&$diterima): void {
                    $diterima = true;
                });

                $channel->set_return_listener(function () use (&$dikembalikan): void {
                    $dikembalikan = true;
                });

                $message = new AMQPMessage(
                    json_encode($pesan->payload, JSON_THROW_ON_ERROR),
                    [
                        'content_type' => 'application/json',
                        'delivery_mode' => 2,
                        'message_id' => $pesan->message_id,
                        'type' => $pesan->jenis,
                        'timestamp' => time(),
                        'app_id' => 'layanan-pemesanan',
                    ],
                );

                $channel->confirm_select();
                $channel->basic_publish($message, $exchange, $pesan->routing_key, true);
                $channel->wait_for_pending_acks_returns(5.0);

                if (! $diterima || $dikembalikan) {
                    throw new RuntimeException("RabbitMQ gagal merutekan atau mengonfirmasi pesan {$pesan->message_id}.");
                }
            } finally {
                $channel->close();
            }
        } finally {
            $connection->close();
        }
    }
}
