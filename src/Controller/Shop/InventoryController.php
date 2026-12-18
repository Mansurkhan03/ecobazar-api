<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\ProductVariant\Inventory;
use App\Component\ProductVariant\StockAdjustment;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Controller\Base\AbstractController;
use App\Entity\InventoryMovement;
use App\Entity\Product;
use App\Entity\ProductVariant;
use App\Entity\ReturnRequest;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function count;
use function gmdate;
use function max;
use function min;
use function strtotime;
use function trim;

#[IsGranted('shop.catalog')]
#[Route('/admin')]
final class InventoryController extends AbstractController
{
    private const FIELDS = ['sku', 'price', 'label', 'unit', 'lowStockThreshold', 'isActive', 'sortOrder'];

    #[Route('/products/{id<\d+>}/variants', methods: ['GET', 'POST'])]
    public function manageVariants(int $id, Request $request, Inventory $inventory, Records $rows): JsonResponse
    {
        $product = $rows->get(Product::class, $id);

        if ($request->isMethod('GET')) {
            return new JsonResponse($inventory->listVariants($id));
        }

        return new JsonResponse($inventory->write($product, Input::read($request, 'stockQuantity', ...self::FIELDS)), 201);
    }

    #[Route('/variants/{id<\d+>}', methods: ['PATCH'])]
    public function update(int $id, Request $request, Inventory $inventory, Records $rows): JsonResponse
    {
        $v = $rows->get(ProductVariant::class, $id);

        return new JsonResponse($inventory->write($rows->get(Product::class, $v->productId), Input::read($request, ...self::FIELDS), $v));
    }

    #[Route('/variants/{id<\d+>}/adjust-stock', defaults: ['_shop_row_locks' => true, '_shop_stock_adjustment' => true], methods: ['POST'])]
    public function adjust(int $id, Request $request, StockAdjustment $adjustment): JsonResponse
    {
        $key = Input::text(trim($request->headers->get('Idempotency-Key', '')), 'Idempotency-Key', 128);
        $data = Input::read($request, 'quantityDelta', 'reason', 'note');

        return new JsonResponse($adjustment->apply(
            $id,
            $key,
            Input::number($data->quantityDelta ?? null, 'quantityDelta', -1000000000),
            Input::text($data->reason ?? null, 'reason'),
            isset($data->note) ? Input::text($data->note, 'note', 2000) : null
        ));
    }

    #[Route('/inventory/low-stock', methods: ['GET'])]
    public function listLowStock(EntityManagerInterface $em): JsonResponse
    {
        $items = $em->createQueryBuilder()->select('v.id, v.productId, p.name AS productName, v.sku, v.label, v.stockQuantity, COALESCE(v.lowStockThreshold, 5) AS lowStockThreshold')
            ->from(ProductVariant::class, 'v')->join(Product::class, 'p', 'WITH', 'p.id = v.productId')
            ->where('v.isActive = true AND v.stockQuantity <= COALESCE(v.lowStockThreshold, 5)')
            ->orderBy('v.stockQuantity')->addOrderBy('v.id')->getQuery()->getResult();

        return new JsonResponse(['items' => $items, 'total' => count($items)]);
    }

    #[Route('/inventory/movements', methods: ['GET'])]
    public function listMovements(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $params = $request->query;
        $query = $em->createQueryBuilder()->from(InventoryMovement::class, 'm')
            ->join(Product::class, 'p', 'WITH', 'p.id = m.productId')
            ->join(ProductVariant::class, 'v', 'WITH', 'v.id = m.variantId')
            ->leftJoin(ReturnRequest::class, 'r', 'WITH', "m.referenceType = 'return_request' AND r.id = m.referenceId");

        foreach (['productId', 'variantId', 'sku', 'reason'] as $key) {
            if ($params->getString($key) !== '') {
                $query->andWhere("m.$key = :$key")->setParameter($key, $params->getString($key));
            }
        }

        foreach (['from', 'to'] as $key) {
            $date = $params->getString($key);

            if ($date === '') {
                continue;
            }

            $stamp = strtotime($date . ' UTC');

            if ($stamp === false || gmdate('Y-m-d', $stamp) !== $date) {
                Input::reject($key);
            }

            $query->andWhere($key === 'from' ? 'm.createdAt >= :from' : 'm.createdAt < :to')
                ->setParameter($key, $stamp + ($key === 'from' ? 0 : 86400));
        }

        $total = $query->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
        $limit = max(1, min(100, $params->getInt('limit', 50)));
        $items = $query->select('m.id, m.productId, m.variantId, m.sku, m.quantityDelta, m.stockBefore, m.stockAfter, m.reason, m.note, m.referenceType, m.referenceId, m.createdBy, m.createdAt, p.name AS productName, v.label, IDENTITY(r.purchase) AS orderId')
            ->orderBy('m.id', 'DESC')->setMaxResults($limit)->setFirstResult(max(0, $params->getInt('page', 1) - 1) * $limit)->getQuery()->getResult();

        return new JsonResponse(['items' => $items, 'total' => (int) $total]);
    }
}

