<?php

declare(strict_types=1);

namespace App\Component\Shop;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use stdClass;

use function array_slice;
use function array_values;
use function gmdate;
use function json_decode;
use function usort;

final readonly class Analytics
{
    public function __construct(private Connection $db, private Catalog $catalog)
    {
    }

    public function report(string $from, string $through): object
    {
        $start = $this->date($from);
        $end = $this->date($through)->modify('+1 day');

        if ($end <= $start || $start->diff($end)->days > 731) {
            Input::reject('through');
        }

        $view = new stdClass();
        $view->currency = $this->catalog->currency();
        $view->timezone = 'UTC';
        $view->orders = 0;
        $view->units = 0;
        $view->revenue = 0;
        $days = new stdClass();
        $products = new stdClass();
        $sql = "SELECT placed, collected, total, items_json, status FROM shop_purchase WHERE currency = ? AND status <> 'cancelled' AND ((placed >= ? AND placed < ?) OR (collected >= ? AND collected < ?))";
        $low = $start->getTimestamp();
        $high = $end->getTimestamp();

        foreach ($this->db->executeQuery($sql, [$view->currency, $low, $high, $low, $high])->iterateAssociative() as $raw) {
            $order = (object) $raw;

            if ($order->placed >= $low && $order->placed < $high) {
                $this->bucket($days, (int) $order->placed)->orders++;
                $view->orders++;

                foreach (json_decode($order->items_json) as $item) {
                    $id = (string) $item->id;
                    $aggregate = $products->$id ?? new stdClass();
                    $aggregate->id = $item->id;
                    $aggregate->name = $item->name;
                    $aggregate->units = ($aggregate->units ?? 0) + $item->quantity;
                    $products->$id = $aggregate;
                    $view->units += $item->quantity;
                }
            }

            if ($order->collected > 0 && $order->collected >= $low && $order->collected < $high) {
                $this->bucket($days, (int) $order->collected)->revenue += $order->total;
                $view->revenue += $order->total;
            }
        }

        $view->series = array_values((array) $days);
        usort($view->series, fn ($a, $b) => $a->date <=> $b->date);
        $ranking = array_values((array) $products);
        usort($ranking, fn ($a, $b) => $b->units <=> $a->units);
        $view->products = array_slice($ranking, 0, 10);
        return $view;
    }

    private function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            Input::reject('date');
        }

        return $parsed;
    }

    private function bucket(stdClass $days, int $timestamp): object
    {
        $date = gmdate('Y-m-d', $timestamp);

        if (!isset($days->$date)) {
            $bucket = new stdClass();
            $bucket->date = $date;
            $bucket->orders = 0;
            $bucket->revenue = 0;
            $days->$date = $bucket;
        }

        return $days->$date;
    }
}

