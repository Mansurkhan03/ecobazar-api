<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Throwable;

use function array_filter;
use function array_values;
use function fclose;
use function fflush;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function in_array;
use function intdiv;
use function json_decode;
use function json_encode;
use function rewind;
use function stream_get_contents;
use function strlen;
use function time;

use const JSON_THROW_ON_ERROR;
use const LOCK_EX;

final readonly class CheckoutMetrics
{
    public function __construct(private ParameterGetter $settings, private LoggerInterface $logger)
    {
    }

    #[AsEventListener(priority: -100)]
    public function record(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !$request->isMethod('POST') || !in_array($request->getPathInfo(), ['/api/checkout/quote', '/api/orders'], true)) {
            return;
        }

        try {
            $this->getSummary($event->getResponse()->getStatusCode() >= 400);
        } catch (Throwable) {
            $this->logger->error('Unable to persist checkout counters.');
        }
    }

    public function getSummary(?bool $failed = null): object
    {
        $file = fopen($this->settings->getString('shop.metrics_path'), 'c+');

        if ($file === false) {
            throw new RuntimeException('Counters unavailable');
        }

        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Cannot lock counters');
            }

            $minute = intdiv(time(), 60);
            $raw = stream_get_contents($file);
            $rows = json_decode($raw === '' ? '[]' : $raw, flags: JSON_THROW_ON_ERROR);
            $rows = array_values(array_filter($rows, static fn (object $row): bool => $row->minute > $minute - 15 && $row->minute <= $minute));

            if ($failed !== null) {
                $this->increment($rows, $minute, $failed);
                $json = json_encode($rows, JSON_THROW_ON_ERROR);
                rewind($file);

                if (!ftruncate($file, 0) || fwrite($file, $json) !== strlen($json) || !fflush($file)) {
                    throw new RuntimeException('Cannot save counters');
                }
            }

            return $this->summarize($rows);
        } finally {
            fclose($file);
        }
    }

    private function increment(array &$rows, int $minute, bool $failed): void
    {
        foreach ($rows as $row) {
            if ($row->minute === $minute) {
                $row->attempts++;
                $row->failures += (int) $failed;
                return;
            }
        }

        $row = new stdClass();
        $row->minute = $minute;
        $row->attempts = 1;
        $row->failures = (int) $failed;
        $rows[] = $row;
    }

    private function summarize(array $rows): object
    {
        $summary = new stdClass();
        $summary->attempts = 0;
        $summary->failures = 0;

        foreach ($rows as $row) {
            $summary->attempts += $row->attempts;
            $summary->failures += $row->failures;
        }

        $summary->rate = $summary->attempts === 0 ? 0 : $summary->failures / $summary->attempts;

        return $summary;
    }
}

