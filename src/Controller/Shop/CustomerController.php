<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Purchase\OrderHistory;
use App\Component\Quote\QuoteRevision;
use App\Component\Refund\Refunds;
use App\Component\ReturnRequest\Returns;
use App\Component\Shop\Accounts;
use App\Component\Shop\Carts;
use App\Component\Shop\Catalog;
use App\Component\Shop\Input;
use App\Component\Shop\Orders;
use App\Component\Shop\Records;
use App\Component\Shop\Reorder;
use App\Component\User\UserManager;
use App\Controller\Base\AbstractController;
use App\Entity\Address;
use App\Entity\Page;
use App\Entity\Product;
use App\Entity\Purchase;
use App\Entity\Wish;
use stdClass;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

use function property_exists;

final class CustomerController extends AbstractController
{
    #[Route('/auth/{action}', requirements: ['action' => 'login|register|logout|recover|reset'], methods: ['POST'])]
    public function authenticate(string $action, Request $request, Accounts $accounts): JsonResponse
    {
        if ($action === 'logout') {
            $this->denyAccessUnlessGranted('ROLE_USER');
            $accounts->revoke($this->getUser());
            return new JsonResponse(null, 204);
        }

        if ($action === 'recover') {
            $accounts->recover(Input::read($request, 'email'));
            return new JsonResponse(null, 202);
        }

        if ($action === 'reset') {
            $accounts->reset(Input::read($request, 'token', 'password'));
            return new JsonResponse(null, 204);
        }

        $input = Input::read($request, 'email', 'password');

        if ($action === 'register') {
            $accounts->register($input);
            return new JsonResponse(null, 201);
        }

        return new JsonResponse($accounts->login($input, $request));
    }

    #[Route('/me', methods: ['GET','PATCH'])]
    public function readProfile(Request $request, Accounts $accounts, UserManager $users): JsonResponse
    {
        $user = $this->getUser();

        if ($request->isMethod('PATCH')) {
            $user->name = Input::text(Input::read($request, 'name')->name ?? null, 'name', 120);
            $users->save($user, true);
        }

        return new JsonResponse($accounts->profile($user));
    }

    #[Route('/me/addresses', methods: ['POST'])]
    #[Route('/me/addresses/{id<\d+>}', methods: ['PUT','DELETE'])]
    public function writeAddress(Request $request, Records $rows, Catalog $catalog, ?int $id = null): JsonResponse
    {
        $user = $this->getUser();
        $address = $id === null ? $rows->createAddress() : $rows->get(Address::class, $id);

        if ($id !== null && $address->owner !== $user->getId()) {
            throw new NotFoundHttpException();
        }

        if ($request->isMethod('DELETE')) {
            $rows->remove($address);
        } else {
            $address->owner = $user->getId();
            $input = Input::read($request, 'address', 'deliveryZoneId');
            $address->deliveryZoneId = $catalog->activeZoneId($input->deliveryZoneId ?? null);
            $address->address = Input::text($input->address ?? null, 'address', 2000);
            $rows->save($address);
        }

        return new JsonResponse(null, 204);
    }

    #[Route('/delivery-zones', methods: ['GET'])]
    public function zones(Catalog $catalog): JsonResponse
    {
        return new JsonResponse($catalog->deliveryZones());
    }

    #[Route('/settings', methods: ['GET'])]
    public function readSettings(Catalog $catalog): JsonResponse
    {
        $settings = $catalog->settings();
        $public = new stdClass();
        $public->storeAddress = $settings->storeAddress;
        $public->storeName = $settings->storeName;
        $public->contactEmail = $settings->contactEmail;
        $public->contactPhone = $settings->contactPhone;
        $public->currency = $catalog->currency();

        return new JsonResponse($public);
    }

    #[Route('/categories', methods: ['GET'])]
    public function listCategories(Catalog $catalog, Request $request): JsonResponse
    {
        if ($request->query->getString('view') === 'cards') {
            return new JsonResponse($catalog->categoryCards($request));
        }

        return new JsonResponse($catalog->categories());
    }

    public function listProducts(Request $request, Catalog $catalog): JsonResponse
    {
        return new JsonResponse($catalog->search($request));
    }

    public function readProduct(int $id, Request $request, Catalog $catalog): JsonResponse
    {
        return new JsonResponse($catalog->project($catalog->product($id), $request));
    }

    #[Route('/products/{id<\d+>}/reviews', methods: ['POST'])]
    public function submitReview(int $id, Request $request, Catalog $catalog, Records $rows): JsonResponse
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $catalog->product($id);
        $input = Input::read($request, 'rating', 'comment');
        $review = $rows->createReview();
        $review->owner = $this->getUser()->getId();
        $review->author = $this->getUser()->name ?: 'Customer';
        $review->productId = $id;
        $review->status = 'pending';
        $review->comment = Input::text($input->comment ?? null, 'comment', 4000);
        $review->rating = Input::number($input->rating ?? null, 'rating', 1);

        if ($review->rating > 5) {
            Input::reject('rating');
        }

        $rows->save($review);
        return new JsonResponse(null, 201);
    }

    #[Route('/wishlist', methods: ['GET'])]
    #[Route('/wishlist/{id<\d+>}', methods: ['PUT','DELETE'])]
    public function handleWishlist(Request $request, Catalog $catalog, Records $rows, ?int $id = null): JsonResponse
    {
        $owner = $this->getUser()->getId();
        $result = [];

        foreach ($rows->list(Wish::class, 'owner', $owner) as $wish) {
            if ($wish->productId === $id) {
                if ($request->isMethod('DELETE')) {
                    $rows->remove($wish);
                }

                return new JsonResponse(null, 204);
            }

            if ($id === null) {
                $p = $rows->find(Product::class, $wish->productId);

                if ($p !== null && $catalog->isPublic($p)) {
                    $result[] = $catalog->project($p, $request);
                }
            }
        }

        if ($id === null) {
            return new JsonResponse($result);
        }

        if ($request->isMethod('PUT')) {
            $catalog->product($id);
            $wish = $rows->createWish();
            $wish->owner = $owner;
            $wish->productId = $id;
            $rows->save($wish);
        }

        return new JsonResponse(null, 204);
    }

    #[Route('/cart', methods: ['GET'])]
    #[Route('/cart/items/{id<\d+>}', methods: ['PUT'])]
    public function handleCart(Request $request, Security $security, Carts $carts, ?int $id = null): JsonResponse
    {
        $owner = $carts->owner($request, $security->getUser());

        if ($id !== null) {
            $data = Input::read($request, 'quantity', 'variantId', 'expectedQuantity');
            $carts->put(
                $owner,
                $id,
                Input::number($data->quantity ?? null, 'quantity'),
                isset($data->variantId) ? Input::number($data->variantId, 'variantId', 1) : null,
                property_exists($data, 'expectedQuantity') ? Input::number($data->expectedQuantity, 'expectedQuantity') : null,
            );
        }

        return $carts->attach($request, new JsonResponse($carts->view($owner, $request)));
    }

    #[Route('/checkout/quote', methods: ['POST'])]
    public function quote(Request $request, Orders $orders): JsonResponse
    {
        return new JsonResponse($orders->quote($this->getUser(), Input::read($request, 'address', 'deliveryZoneId', 'delivery', 'payment', 'promoCode')));
    }

    #[Route('/orders', methods: ['GET'])]
    public function listOrders(Request $request, OrderHistory $history): JsonResponse
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 10);

        return new JsonResponse($history->listOrders($this->getUser(), $page, $limit));
    }

    #[Route('/orders', defaults: ['_shop_row_locks' => true], methods: ['POST'])]
    public function placeOrder(Request $request, Orders $orders): JsonResponse
    {
        $input = Input::read($request, 'quoteId', 'promoCode', 'expectedTotal');
        $id = Input::number($input->quoteId ?? null, 'quoteId', 1);
        $key = Input::text($request->headers->get('Idempotency-Key'), 'Idempotency-Key', 100);
        $expected = property_exists($input, 'expectedTotal') ? Input::number($input->expectedTotal, 'expectedTotal', 0, 9007199254740991) : null;
        $result = $orders->place($this->getUser(), $id, $key, $input->promoCode ?? null, $expected);

        if ($result instanceof QuoteRevision) {
            $response = new JsonResponse($result, 409);
            $request->attributes->set('_shop_quote_revision', $response);

            return $response;
        }

        return new JsonResponse($result);
    }

    #[Route('/orders/{id<\d+>}/reorder', methods: ['GET', 'POST'])]
    public function reorder(int $id, Request $request, Reorder $reorder): JsonResponse
    {
        $revision = $request->isMethod('POST') ? Input::text(Input::read($request, 'revision')->revision ?? null, 'revision', 64) : null;
        $result = $reorder->review($id, $this->getUser(), $revision);

        return new JsonResponse($result, 200, ['Cache-Control' => 'private, no-store']);
    }

    #[Route('/orders/{id<\d+>}', methods: ['GET'])]
    public function readOrder(int $id, Records $rows, Orders $orders, Returns $returns, Refunds $refunds): JsonResponse
    {
        $order = $rows->get(Purchase::class, $id);

        if ($order->owner !== $this->getUser()->getId()) {
            throw new NotFoundHttpException();
        }

        $view = $orders->view($order);
        $returns->describe($order, $view, false);
        $refunds->describe($order, $view, false);

        return new JsonResponse($view);
    }

    #[Route('/content/{slug}', methods: ['GET'])]
    public function readContent(string $slug, Records $rows): JsonResponse
    {
        $page = $rows->list(Page::class, 'slug', $slug)[0] ?? null;

        if ($page === null || !$page->published) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse($page);
    }
}

