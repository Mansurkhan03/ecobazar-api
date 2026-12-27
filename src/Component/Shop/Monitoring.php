<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Throwable;

use function array_filter;
use function array_reverse;
use function array_slice;
use function array_values;
use function bin2hex;
use function fclose;
use function fflush;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function in_array;
use function is_resource;
use function is_string;
use function json_decode;
use function json_encode;
use function max;
use function microtime;
use function preg_match;
use function random_bytes;
use function rewind;
use function str_starts_with;
use function stream_get_contents;
use function strlen;
use function time;

final readonly class Monitoring
{
    public function __construct(
        #[Autowire('%env(default:shop.monitor_default:MONITOR_FILE)%')] private string $path,
        #[Autowire('%env(default::SHOP_RELEASE)%')] private ?string $release,
    ) {
    }

    private function requestId(Request $request): string
    {
        if (!$request->attributes->has('_trace')) {
            $request->attributes->set('_trace', bin2hex(random_bytes(16)));
        }
        return $request->attributes->get('_trace');
    }

    #[AsEventListener(priority:-110)]
    public function record(ResponseEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        $response = $event->getResponse();
        $response->headers->set('X-Request-ID', $this->requestId($request));
        $status = $response->getStatusCode();
        $now = microtime(true);
        $ms = max(0, (int)(($now - $request->server->get('REQUEST_TIME_FLOAT', $now)) * 1000));

        if ($status >= 500 || $ms >= 1500) {
            $client = (string)$request->headers->get('X-Shop-Release');
            $this->append($request, $status >= 500 ? 'server' : 'slow', $client, $status, $ms);
        }
    }

    public function browser(Request $request): void
    {
        if (strlen($request->getContent()) > 160) {
            Input::reject('event');
        }
        $input = Input::read($request, 'kind', 'client');

        if (!in_array($input->kind ?? null, ['vue','error','rejection','network'], true) || !is_string($input->client ?? null) || !preg_match('/^(app|admin)@[a-f0-9]{7,40}$/D', $input->client)) {
            Input::reject('event');
        }
        $this->append($request, $input->kind, $input->client, 0, 0);
    }

    private function append(Request $request, string $kind, string $client, int $status, int $ms): void
    {
        // Only stable identifiers. Never serialize URLs, request bodies, exceptions or headers.
        $route = (string)$request->attributes->get('_route');
        $this->events([
            'time' => time(),'id' => $this->requestId($request),'kind' => $kind,
            'release' => preg_match('/^[a-f0-9]{7,40}$/D', (string)$this->release) ? $this->release : 'local',
            'client' => preg_match('/^(app|admin)@[a-f0-9]{7,40}$/D', $client) ? $client : '',
            'route' => preg_match('/^[a-zA-Z0-9_.-]{1,120}$/D', $route) ? $route : 'api',
            'status' => $status,'ms' => $ms,
        ]);
    }

    public function events(?array $entry = null): array
    {
        try {
            $file = @fopen($this->path, 'c+');

            if (!$file || !flock($file, LOCK_EX)) {
                return [];
            }
            $rows = json_decode(stream_get_contents($file), true) ?: [];
            $start = time() - 900;
            $rows = array_values(array_filter($rows, static fn ($row) => $row['time'] >= $start));

            if ($entry) {
                $rows[] = $entry;
                $rows = array_slice($rows, -300);
                rewind($file);
                ftruncate($file, 0);
                fwrite($file, json_encode($rows, JSON_THROW_ON_ERROR));
                fflush($file);
            }
            return array_reverse($rows);
        } catch (Throwable) {
            return [];
        } finally {
            if (isset($file) && is_resource($file)) {
                fclose($file);
            }
        }
    }
}
