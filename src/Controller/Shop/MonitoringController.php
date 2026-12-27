<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Shop\Monitoring;
use App\Controller\Base\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MonitoringController extends AbstractController
{
    #[Route('/telemetry', methods:['POST'])]
    public function report(Request $request, Monitoring $monitor): JsonResponse
    {
        $monitor->browser($request);
        return new JsonResponse(null, 204);
    }

    #[Route('/admin/monitoring', methods:['GET'])]
    #[IsGranted('shop.administration')]
    public function recent(Monitoring $monitor): JsonResponse
    {
        return new JsonResponse(['items' => $monitor->events()], headers:['Cache-Control' => 'private, no-store']);
    }

    #[Route('/admin/monitoring/control', methods:['POST'])]
    #[IsGranted('shop.administration')]
    public function control(#[Autowire('%env(default::MONITOR_CONTROL)%')] ?string $mode): JsonResponse
    {
        if ($mode !== 'staging') {
            return new JsonResponse(null, 404);
        }
        return new JsonResponse(['detail' => 'Monitoring test'], 500);
    }
}
