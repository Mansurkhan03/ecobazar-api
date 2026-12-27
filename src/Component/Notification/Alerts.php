<?php

declare(strict_types=1);

namespace App\Component\Notification;

use App\Component\Shop\Input;
use App\Entity\InventoryMovement;
use App\Entity\Purchase;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

use function array_is_list;
use function array_unique;
use function array_values;
use function in_array;
use function is_array;
use function json_decode;
use function json_encode;
use function rtrim;
use function time;

final readonly class Alerts
{
    private const TOPICS = ['placed','paid','packing','shipped','delivered','cancelled','low_stock'];

    public function __construct(private Connection $db, private Telegram $telegram)
    {
    }

    private function topics(): array
    {
        return json_decode($this->db->fetchOne('SELECT topics FROM shop_alert_settings WHERE id=1'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function settings(?object $input): array
    {
        if ($input !== null) {
            $topics = $input->topics ?? null;

            if (!is_array($topics) || !array_is_list($topics)) {
                Input::reject('topics');
            }

            foreach ($topics as $topic) {
                if (!in_array($topic, self::TOPICS, true)) {
                    Input::reject('topics');
                }
            }
            $this->db->update('shop_alert_settings', ['topics' => json_encode(array_values(array_unique($topics)))], ['id' => 1]);
        }
        return ['available' => self::TOPICS,'topics' => $this->topics(),'configured' => $this->telegram->ready(),
            'pending' => (int)$this->db->fetchOne('SELECT COUNT(*) FROM shop_alert WHERE due_at IS NOT NULL'),
            'failed' => (int)$this->db->fetchOne('SELECT COUNT(*) FROM shop_alert WHERE due_at IS NULL AND sent_at IS NULL')];
    }

    public function order(Purchase $order, ?string $topic = null): void
    {
        $topic ??= $order->status;
        $this->queue(
            "order:$order->id:$topic",
            $topic,
            "$order->reference · $topic\n$order->total $order->currency (minor units)",
            "orders/$order->id"
        );
    }

    public function stock(InventoryMovement $entry, string $name): void
    {
        $this->queue(
            "stock:$entry->id",
            'low_stock',
            "Low stock · $entry->sku · $name\nRemaining: $entry->stockAfter",
            'inventory'
        );
    }

    private function queue(string $key, string $topic, string $text, string $path): void
    {
        if (!$this->telegram->ready() || !in_array($topic, $this->topics(), true)) {
            return;
        }
        $message = $text."\n".rtrim($this->telegram->admin, '/').'/#/'.$path;
        $this->db->executeStatement(
            'INSERT INTO shop_alert (event_key,topic,destination,message,due_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE event_key=event_key',
            [$key,$topic,$this->telegram->chat,$message,time()]
        );
    }

    /** Claim with a lease, without holding a database transaction during network I/O. */
    public function deliver(callable $send): int
    {
        if (!$this->telegram->ready()) {
            return 0;
        }
        $failed = 0;
        $now = time();
        $topics = $this->topics();

        if (!$topics) {
            return 0;
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM shop_alert WHERE topic IN (?) AND due_at<=? AND destination=? ORDER BY due_at,event_key LIMIT 25',
            [$topics,$now,$this->telegram->chat],
            [ArrayParameterType::STRING]
        );

        foreach ($rows as $row) {
            $key = $row['event_key'];
            $attempt = (int)$row['attempts'] + 1;

            if (!$this->db->executeStatement('UPDATE shop_alert SET attempts=?,due_at=? WHERE event_key=? AND attempts=? AND due_at<=?', [$attempt,time() + 60,$key,$attempt - 1,$now])) {
                continue;
            }
            $ok = $send($row['message']);
            $failed += (int)!$ok;
            $retry = $ok || $attempt >= 6 ? null : time() + 30 * 2 ** ($attempt - 1);
            $this->db->update('shop_alert', ['sent_at' => $ok ? time() : null,'due_at' => $retry], ['event_key' => $key,'attempts' => $attempt]);
        }
        return $failed;
    }
}
