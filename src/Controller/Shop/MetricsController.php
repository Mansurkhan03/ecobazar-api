<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Core\ParameterGetter;
use App\Component\Shop\CheckoutMetrics;
use App\Component\Shop\Monitoring;
use App\Controller\Base\AbstractController;
use Doctrine\DBAL\Connection;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

use function array_column;
use function array_count_values;
use function fclose;
use function fgets;
use function hash_equals;
use function str_starts_with;
use function stream_set_timeout;
use function stream_socket_client;

final class MetricsController extends AbstractController
{
    #[Route('/metrics', methods: ['GET'])]
    public function readMetrics(Request $request, ParameterGetter $settings, Connection $db, CheckoutMetrics $metrics, Monitoring $monitor): JsonResponse
    {
        $secret = $settings->getString('shop.metrics_token');

        if ($secret === '' || !hash_equals($secret, (string) $request->headers->get('X-Metrics-Token'))) {
            return new JsonResponse(null, 403);
        }

        $status = new stdClass();
        $status->database = $this->isReady($db);
        $status->mailer = $this->isListening($settings);
        $status->checkout = $metrics->getSummary();
        $status->events = array_count_values(array_column($monitor->events(), "kind"));
        $response = new JsonResponse($status);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function isReady(Connection $db): bool
    {
        try {
            return (int) $db->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1') === 1;
        } catch (Throwable) {
            return false;
        }
    }

    private function isListening(ParameterGetter $settings): bool
    {
        $scheme = $settings->getString('shop.smtp_tls') === 'ssl' ? 'ssl' : 'tcp';
        $address = $scheme . '://' . $settings->getString('shop.smtp_host') . ':' . $settings->getInt('shop.smtp_port');
        $socket = @stream_socket_client($address, timeout: 3);

        if ($socket === false) {
            return false;
        }

        try {
            stream_set_timeout($socket, 3);

            return str_starts_with((string) fgets($socket, 512), '220');
        } finally {
            fclose($socket);
        }
    }
}

