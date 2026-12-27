<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use App\Component\ProductVariant\Inventory;
use App\Entity\CartLine;
use App\Entity\Product;
use App\Entity\User;
use stdClass;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use function bin2hex;
use function hash;
use function min;
use function preg_match;
use function random_bytes;

final readonly class Carts
{
    public function __construct(private Inventory $inventory, private Catalog $catalog, private Records $rows, private ParameterGetter $parameters)
    {
    }

    public function owner(Request $request, ?User $user): string
    {
        if ($user !== null) {
            return 'u:' . $user->getId();
        }

        $token = $request->cookies->get('shop_cart', '');

        if (preg_match('/^[0-9a-f]{64}$/D', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $request->attributes->set('_guest', $token);
        }

        return 'g:' . hash('sha256', $token);
    }

    public function attach(Request $request, Response $response): Response
    {
        if ($request->attributes->has('_guest')) {
            $crossSite = $this->parameters->getBool('shop.secure_cookies');
            $cookie = Cookie::create('shop_cart', $request->attributes->get('_guest'))
                ->withSecure($crossSite || $request->isSecure())
                ->withHttpOnly(true)
                ->withSameSite($crossSite ? Cookie::SAMESITE_NONE : Cookie::SAMESITE_LAX)
                ->withExpires('+30 days');
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    public function lines(string $owner): array
    {
        return $this->rows->list(CartLine::class, 'owner', $owner);
    }

    public function put(string $owner, int $id, int $quantity, ?int $variantId = null, ?int $expectedQuantity = null): void
    {
        $variant = $this->inventory->resolve($id, $variantId);
        $found = null;

        foreach ($this->lines($owner) as $line) {
            if ($line->variantId === $variant->id) {
                $found = $line;
            }
        }

        if ($expectedQuantity !== null && ($found?->quantity ?? 0) !== $expectedQuantity) {
            throw new ConflictHttpException('Cart quantity changed. Refresh the cart before editing this item.');
        }

        if ($quantity === 0) {
            if ($found !== null) {
                $this->rows->remove($found);
            }

            return;
        }

        $this->catalog->product($id);

        if (!$variant->isActive || $quantity > $variant->stockQuantity) {
            Input::reject('quantity');
        }

        $line = $found ?? $this->rows->createCartLine();
        $line->owner = $owner;
        $line->productId = $id;
        $line->variantId = $variant->id;
        $line->quantity = $quantity;
        $this->rows->save($line);
    }

    public function merge(Request $request, User $user): void
    {
        $owner = $this->owner($request, $user);

        foreach ($this->lines($this->owner($request, null)) as $guest) {
            $p = $this->rows->find(Product::class, $guest->productId);

            $variant = $this->inventory->resolve($guest->productId, $guest->variantId);

            if ($variant->isActive && $p !== null && $this->catalog->isPublic($p)) {
                $existing = 0;

                foreach ($this->lines($owner) as $line) {
                    if ($line->variantId === $guest->variantId) {
                        $existing = $line->quantity;
                    }
                }

                // A guest merge must never reduce an existing saved line when stock has fallen.
                if ($variant->stockQuantity > $existing) {
                    $this->put($owner, $p->id, min($existing + $guest->quantity, $variant->stockQuantity), $variant->id);
                }
            }

            $this->rows->remove($guest);
        }
    }

    public function view(string $owner, Request $request): object
    {
        $result = new stdClass();
        $result->items = [];

        foreach ($this->lines($owner) as $line) {
            $p = $this->rows->get(Product::class, $line->productId);
            $item = new stdClass();
            $item->product = $this->catalog->project($p, $request);

            $variant = $this->inventory->resolve($p->id, $line->variantId);
            $item->variantId = $item->product->variantId = $variant->id;
            $item->sku = $item->product->sku = $variant->sku;
            $item->variantLabel = $item->product->variantLabel = $variant->label;
            $item->product->stock = $variant->stockQuantity;
            $item->product->price = $variant->price;
            $item->product->unit = $variant->unit;

            if (!$variant->isActive || !$this->catalog->isPublic($p)) {
                $item->product->stock = 0;
                $item->product->name = 'Unavailable product';
                $item->product->description = '';
                $item->product->images = [];
                $item->product->variants = [];
            }

            $item->quantity = $line->quantity;
            $result->items[] = $item;
        }

        return $result;
    }
}

