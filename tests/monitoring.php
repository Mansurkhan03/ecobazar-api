<?php

declare(strict_types=1);

use App\Component\Shop\Monitoring;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

require __DIR__.'/../vendor/autoload.php';

$kernel = new class () implements HttpKernelInterface {
    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        return new Response();
    }
};
$file = tempnam(sys_get_temp_dir(), 'monitor-');
try {
    $monitor = new Monitoring($file, 'abc1234');
    foreach ([0, 2] as $elapsed) {
        $request = Request::create('/api/products?q=test-secret');
        $request->server->set('REQUEST_TIME_FLOAT', microtime(true) - $elapsed);
        $request->headers->set('Authorization', 'Bearer test-secret');
        $request->headers->set('X-Shop-Release', 'app@1234abc');
        $response = new Response();
        $monitor->record(new ResponseEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $response));
        assert(count($monitor->events()) === (int) ($elapsed > 0));
    }
    $row = $monitor->events()[0];
    assert($row['ms'] >= 2000 && $row['kind'] === 'slow');
    assert($row['client'] === 'app@1234abc' && $row['id'] === $response->headers->get('X-Request-ID'));
    assert(!str_contains(file_get_contents($file), 'test-secret'));
    echo "Verified slow response correlation and redaction.\n";
} finally {
    unlink($file);
}
