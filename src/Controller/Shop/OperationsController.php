<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\CatalogTransfer\Transfer;
use App\Component\Notification\Alerts;
use App\Component\Shop\Input;
use App\Controller\Base\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
final class OperationsController extends AbstractController
{
    #[Route('/catalog/import', methods:['POST'])]
    #[IsGranted('shop.catalog')]
    public function import(Request $request, Transfer $transfer): JsonResponse
    {
        return new JsonResponse($transfer->process(Input::read($request, 'format', 'file', 'revision')));
    }

    #[Route('/catalog/export', methods:['GET'])]
    #[IsGranted('shop.catalog')]
    public function export(Request $request, Transfer $transfer): JsonResponse
    {
        return new JsonResponse($transfer->export($request));
    }

    #[Route('/alerts', methods:['GET','PATCH'])]
    #[IsGranted('shop.administration')]
    public function settings(Request $request, Alerts $alerts): JsonResponse
    {
        return new JsonResponse($alerts->settings($request->isMethod('GET') ? null : Input::read($request, 'topics')));
    }
}
