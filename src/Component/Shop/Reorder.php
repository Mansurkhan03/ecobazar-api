<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Entity\Purchase;
use App\Entity\User;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_column;
use function hash;
use function json_decode;
use function json_encode;
use function max;
use function min;

use const JSON_THROW_ON_ERROR;

final readonly class Reorder
{
    public function __construct(private Records $rows, private Catalog $catalog, private Carts $carts, private Connection $db)
    {
    }

    /** POST runs under the same write lock as ordinary cart edits. */
    public function review(int $id, User $user, ?string $revision): object
    {
        $order = $this->rows->get(Purchase::class, $id);

        if ($order->owner !== $user->getId()) {
            throw new NotFoundHttpException('Record unavailable.');
        }

        $owner = 'u:' . $order->owner;
        $quantities = array_column($this->carts->lines($owner), 'quantity', 'variantId');
        $currency = $this->catalog->currency();
        $items = [];
        $updates = [];

        $lines = json_decode($order->itemsJson, false, 512, JSON_THROW_ON_ERROR);
        $packs = $order->currency !== $currency ? [] : $this->db->fetchAllAssociativeIndexed(
            'SELECT v.id, v.product_id, v.price, v.stock_quantity, v.label
             FROM shop_product_variant v
             JOIN shop_product p ON p.id = v.product_id
             JOIN shop_category c ON c.id = p.category_id
             WHERE v.id IN (?) AND v.is_active = 1 AND p.published = 1 AND c.visible = 1 AND p.currency = ?',
            [array_column($lines, 'variantId'), $currency],
            [ArrayParameterType::INTEGER],
        );

        foreach ($lines as $item) {
            // A legacy line without a variant cannot safely be mapped to today's default.
            $variantId = $item->variantId ?? 0;
            $pack = $packs[$variantId] ?? null;
            $available = $pack && (int) $pack['product_id'] === ($item->productId ?? $item->id ?? null);
            $existing = $quantities[$variantId] ?? 0;
            $quantity = $available ? min($item->quantity, max(0, (int) $pack['stock_quantity'] - $existing)) : 0;
            $items[] = [
                'name' => $item->name ?? $item->title,
                'label' => $available ? $pack['label'] : ($item->variantLabel ?? ''),
                'requested' => $item->quantity,
                'existing' => $existing,
                'quantity' => $quantity,
                'oldPrice' => $item->unitPrice ?? $item->price ?? null,
                'price' => $available ? (int) $pack['price'] : null,
            ];

            if ($quantity > 0) {
                $quantities[$variantId] = $existing + $quantity;
                $updates[] = [$owner, (int) $pack['product_id'], $existing + $quantity, $variantId, $existing];
            }
        }

        $version = hash('sha256', json_encode([$id, $currency, $items, $updates], JSON_THROW_ON_ERROR));

        if ($revision !== null) {
            if ($version !== $revision || $updates === []) {
                throw new ConflictHttpException('Reorder changed. Review the items again.');
            }

            foreach ($updates as $update) {
                $this->carts->put(...$update);
            }
        }

        return (object) ['revision' => $version, 'currency' => $order->currency, 'items' => $items];
    }
}
