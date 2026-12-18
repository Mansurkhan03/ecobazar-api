<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Refund\Refunds;
use App\Component\ReturnRequest\Returns;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Component\Shop\Transactions;
use App\Controller\Base\AbstractController;
use App\Entity\Refund;
use App\Entity\ReturnRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function trim;

final class AfterSaleController extends AbstractController
{
    #[Route('/orders/{id<\d+>}/returns', defaults: ['_shop_row_locks' => true], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function submit(int $id, Request $request, Transactions $transactions, Returns $returns): JsonResponse
    {
        $order = $transactions->lockOrder($id);

        if ($order === null || $order->owner !== $this->getUser()->getId()) {
            throw new NotFoundHttpException();
        }

        $key = Input::text(trim($request->headers->get('Idempotency-Key', '')), 'Idempotency-Key', 128);
        $result = $returns->submit($order, Input::read($request, 'items', 'customerNotes'), $key);

        return new JsonResponse($result->request, $result->created ? 201 : 200);
    }

    #[Route('/admin/returns', methods: ['GET'])]
    #[IsGranted('shop.fulfillment')]
    public function listReturns(Request $request, Returns $returns): JsonResponse
    {
        $q = $request->query;

        return new JsonResponse($returns->getPage($q->getString('status'), $q->getString('q'), $q->getInt('page', 1), $q->getInt('limit', 20)));
    }

    #[Route('/admin/returns/{id<\d+>}/transitions', methods: ['POST'])]
    #[IsGranted('shop.fulfillment')]
    public function inspect(int $id, Request $request, Records $rows, Returns $returns): JsonResponse
    {
        $input = Input::read($request, 'transition', 'inspectionNotes', 'items');

        return new JsonResponse($returns->transition($rows->get(ReturnRequest::class, $id), $input));
    }

    #[Route('/admin/orders/{id<\d+>}/refunds', defaults: ['_shop_row_locks' => true], methods: ['POST'])]
    #[IsGranted('shop.refunds')]
    public function record(int $id, Request $request, Transactions $transactions, Refunds $refunds): JsonResponse
    {
        $input = Input::read($request, 'amount', 'currency', 'provider', 'reason', 'status', 'providerRefundId', 'returnId');
        $key = Input::text(trim($request->headers->get('Idempotency-Key', '')), 'Idempotency-Key', 128);
        $order = $transactions->lockOrder($id) ?? throw new NotFoundHttpException();
        $result = $refunds->record($order, $input, $key, $this->getUser()->getId());

        return new JsonResponse($result->refund, $result->created ? 201 : 200);
    }

    #[Route('/admin/refunds/{id<\d+>}', methods: ['PATCH'])]
    #[IsGranted('shop.refunds')]
    public function resolve(int $id, Request $request, Records $rows, Refunds $refunds): JsonResponse
    {
        return new JsonResponse($refunds->resolve($rows->get(Refund::class, $id), Input::read($request, 'status', 'providerRefundId')));
    }
}

