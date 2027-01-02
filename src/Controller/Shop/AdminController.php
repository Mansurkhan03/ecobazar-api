<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Media\Uploads;
use App\Component\PaymentTransaction\Ledger;
use App\Component\Refund\Refunds;
use App\Component\ReturnRequest\Returns;
use App\Component\Shop\{Administration, Analytics, Catalog, Input, Orders, Records};
use App\Controller\Base\AbstractController;
use App\Entity\{Category, Purchase, Review};
use App\Entity\Media;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

use function array_map;
use function gmdate;
use function in_array;
use function time;

#[Route('/admin')]
final class AdminController extends AbstractController
{
    #[Route('/analytics', methods: ['GET'])]
    #[IsGranted('shop.administration')]
    public function getReport(Request $request, Analytics $analytics): JsonResponse
    {
        return new JsonResponse($analytics->report($request->query->getString('from', gmdate('Y-m-d', time() - 29 * 86400)), $request->query->getString('to', gmdate('Y-m-d'))));
    }

    #[Route('/category-options', methods: ['GET'])]
    #[IsGranted('shop.catalog')]
    public function listOptions(Records $rows): JsonResponse
    {
        return new JsonResponse($rows->list(Category::class));
    }

    #[Route('/media', methods: ['GET'])]
    #[IsGranted('shop.catalog')]
    public function library(Request $request, Catalog $catalog, Connection $db): JsonResponse
    {
        $page = Input::number($request->query->getInt('page', 1), 'page', 1, 10000000);
        $ids = $db->fetchFirstColumn('SELECT id FROM shop_media ORDER BY id DESC LIMIT 24 OFFSET '.(($page - 1) * 24));
        $images = $catalog->images($ids, $request);
        return new JsonResponse(['items' => array_map(static fn ($id) => $images[$id], $ids),'total' => (int)$db->fetchOne('SELECT COUNT(*) FROM shop_media')]);
    }

    #[Route('/media/{id<\d+>}', methods:['PATCH'])]
    #[IsGranted('shop.catalog')]
    public function retain(int $id, Request $request, Records $rows, Catalog $catalog): JsonResponse
    {
        $media = $rows->get(Media::class, $id);
        $media->inLibrary = Input::flag(Input::read($request, 'inLibrary')->inLibrary ?? null, 'inLibrary');
        $rows->save($media);
        return new JsonResponse($catalog->image($id, $request));
    }

    #[Route('/media', methods: ['POST'])]
    #[IsGranted('shop.catalog')]
    public function upload(Request $request, Uploads $uploads, Catalog $catalog): JsonResponse
    {
        return new JsonResponse($catalog->image($uploads->store($request->files->get('file'))->id, $request), 201);
    }

    #[Route('/settings', methods: ['GET','PATCH'])]
    #[IsGranted('shop.administration')]
    public function configure(Request $request, Administration $admin, Catalog $catalog): JsonResponse
    {
        $view = $request->isMethod('GET') ? $admin->view($catalog->settings(), $request) : $admin->write('settings', $request, null);
        return new JsonResponse($view);
    }

    #[Route('/{resource}', requirements: ['resource' => 'products|categories|delivery|delivery-zones|content|orders|reviews'], methods: ['GET','POST'])]
    #[IsGranted('shop.resource', subject:'resource')]
    public function collect(string $resource, Request $request, Administration $admin): JsonResponse
    {
        if ($resource === 'orders' && !$request->isMethodSafe()) {
            $this->denyAccessUnlessGranted('shop.administration');
        }

        if ($request->isMethod('GET')) {
            return new JsonResponse($admin->list($resource, $request));
        }

        return new JsonResponse($admin->write($resource, $request, null), 201);
    }

    #[Route('/{resource}/{id<\d+>}', requirements: ['resource' => 'products|categories|delivery|delivery-zones|content|orders|reviews'], methods: ['GET','PATCH','DELETE'])]
    #[IsGranted('shop.resource', subject:'resource')]
    public function manage(string $resource, int $id, Request $request, Administration $admin, Records $rows, Ledger $ledger, Returns $returns, Refunds $refunds): JsonResponse
    {
        if ($resource === 'orders' && !$request->isMethodSafe()) {
            $this->denyAccessUnlessGranted('shop.administration');
        }

        if ($request->isMethod('DELETE')) {
            $admin->delete($resource, $id);
            return new JsonResponse(null, 204);
        }

        $view = $request->isMethod('GET') ? $admin->view($rows->get($admin->type($resource), $id), $request) : $admin->write($resource, $request, $id);

        if ($resource === 'orders') {
            if ($this->isGranted('shop.payments')) {
                $view->transactions = $ledger->getHistory($id);
            }
            $order = $rows->get(Purchase::class, $id);
            $returns->describe($order, $view, true);

            if ($this->isGranted('shop.refunds')) {
                $refunds->describe($order, $view, true);
            }
        }

        return new JsonResponse($view);
    }

    #[Route('/orders/{id<\d+>}/transitions', methods: ['POST'])]
    #[IsGranted('shop.fulfillment')]
    public function transition(int $id, Request $request, Orders $orders, Records $rows): JsonResponse
    {
        return new JsonResponse($orders->transition($rows->get(Purchase::class, $id), Input::read($request, 'transition', 'version', 'carrier', 'trackingNumber', 'trackingUrl')));
    }

    #[Route('/reviews/{id<\d+>}/moderation', methods: ['POST'])]
    #[IsGranted('shop.administration')]
    public function moderate(int $id, Request $request, Records $rows, Administration $admin): JsonResponse
    {
        $review = $rows->get(Review::class, $id);
        $decision = Input::read($request, 'decision')->decision ?? null;

        if (!in_array($decision, $admin->view($review, $request)->allowedDecisions, true)) {
            Input::reject('decision');
        }

        $review->status = $decision === 'approve' ? 'approved' : 'rejected';
        $rows->save($review);
        return new JsonResponse($admin->view($review, $request));
    }
}

