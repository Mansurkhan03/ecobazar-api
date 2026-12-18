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

        $view = $this->createTotals();
        $view->currency = $this->catalog->currency();
        $view->timezone = 'UTC';
        $view->units = 0;
        $days = new stdClass();
        $low = $start->getTimestamp();
        $high = $end->getTimestamp();
        $view->products = $this->rankProducts($view, $days, $low, $high);
        $this->collectRevenue($days, $view->currency, $low, $high);
        $view->series = array_values((array) $days);
        usort($view->series, fn ($a, $b) => $a->date <=> $b->date);

        foreach ($view->series as $day) {
            $this->calculateNet($day);
            $view->orders += $day->orders;
            $view->grossRevenue += $day->grossRevenue;
            $view->refundedAmount += $day->refundedAmount;
        }

        $this->calculateNet($view);

        return $view;
    }

    private function createTotals(): stdClass
    {
        $totals = new stdClass();
        $totals->orders = 0;
        $totals->grossRevenue = 0;
        $totals->refundedAmount = 0;

        return $totals;
    }

    private function calculateNet(stdClass $totals): void
    {
        $totals->netRevenue = $totals->grossRevenue - $totals->refundedAmount;
        $totals->revenue = $totals->netRevenue;
    }

    private function collectRevenue(stdClass $days, string $currency, int $low, int $high): void
    {
        $sql = <<<'SQL'
            SELECT MIN(collected) AS event_time, SUM(total) AS gross, 0 AS refunded
            FROM shop_purchase
            WHERE currency = ? AND collected >= ? AND collected < ?
              AND collected > 0 AND payment_status = 'paid' AND status <> 'cancelled'
            GROUP BY collected DIV 86400
            UNION ALL
            SELECT MIN(completed_at), 0, SUM(amount)
            FROM shop_refund
            WHERE currency = ? AND completed_at >= ? AND completed_at < ? AND status = 'completed'
            GROUP BY completed_at DIV 86400
            SQL;
        $rows = $this->db->executeQuery($sql, [$currency, $low, $high, $currency, $low, $high]);

        foreach ($rows->iterateNumeric() as [$timestamp, $gross, $refunded]) {
            $day = $this->bucket($days, (int) $timestamp);
            $day->grossRevenue += (int) $gross;
            $day->refundedAmount += (int) $refunded;
        }
    }

    private function rankProducts(stdClass $view, stdClass $days, int $low, int $high): array
    {
        $products = new stdClass();
        $sql = "SELECT placed, items_json FROM shop_purchase WHERE currency = ? AND status <> 'cancelled' AND placed >= ? AND placed < ?";
        $rows = $this->db->executeQuery($sql, [$view->currency, $low, $high]);

        foreach ($rows->iterateNumeric() as [$placed, $items]) {
            $this->bucket($days, (int) $placed)->orders++;

            foreach (json_decode($items) as $item) {
                $id = (string) $item->id;
                $aggregate = $products->$id ?? new stdClass();
                $aggregate->id = $item->id;
                $aggregate->name = $item->name;
                $aggregate->units = ($aggregate->units ?? 0) + $item->quantity;
                $products->$id = $aggregate;
                $view->units += $item->quantity;
            }
        }

        $ranking = array_values((array) $products);
        usort($ranking, fn ($a, $b) => $b->units <=> $a->units);

        return array_slice($ranking, 0, 10);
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
            $bucket = $this->createTotals();
            $bucket->date = $date;
            $days->$date = $bucket;
        }

        return $days->$date;
    }
}

