<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\PromoCode\Promotions;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Controller\Base\AbstractController;
use App\Entity\PromoCode;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function count;

#[IsGranted('shop.promos')]
#[Route('/admin/promo-codes')]
final class PromoCodeController extends AbstractController
{
    #[Route('', methods: ['GET', 'POST'])]
    public function collect(Request $request, Records $rows, Promotions $promotions): JsonResponse
    {
        if ($request->isMethod('POST')) {
            return new JsonResponse($promotions->save(Input::read($request, ...Promotions::FIELDS)), 201);
        }

        $items = $rows->list(PromoCode::class);

        return new JsonResponse(['items' => $items, 'total' => count($items)]);
    }

    #[Route('/{id<\d+>}', methods: ['GET', 'PATCH', 'DELETE'])]
    public function manage(int $id, Request $request, Records $rows, Promotions $promotions): JsonResponse
    {
        $promo = $rows->get(PromoCode::class, $id);

        if ($request->isMethod('DELETE')) {
            $promo->isActive = false;
            $promotions->save(new stdClass(), $promo);

            return new JsonResponse(null, 204);
        }

        if ($request->isMethod('PATCH')) {
            $promotions->save(Input::read($request, ...Promotions::FIELDS), $promo);
        }

        return new JsonResponse($promo);
    }
}

