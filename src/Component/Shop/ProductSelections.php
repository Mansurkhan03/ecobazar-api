<?php

declare(strict_types=1);

namespace App\Component\Shop;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\Request;

use function array_column;
use function array_filter;
use function array_merge;
use function array_unique;
use function array_values;
use function usort;

final readonly class ProductSelections
{
    public function __construct(private Connection $db, private Catalog $catalog)
    {
    }

    public function sections(Request $request, array $entries): array
    {
        $currency = $this->catalog->currency();
        $base = ' FROM shop_product p JOIN shop_category c ON c.id=p.category_id ';
        $available = ' WHERE p.published=1 AND c.visible=1 AND p.currency=?
            AND EXISTS (SELECT 1 FROM shop_product_variant v WHERE v.product_id=p.id AND v.is_active=1 AND v.stock_quantity>0) ';
        $groups = [];
        $groups['popular'] = $this->db->fetchFirstColumn("SELECT p.id $base
            JOIN (SELECT line.product_id, SUM(line.units) AS units
                FROM shop_purchase o JOIN JSON_TABLE(o.items_json, '$[*]' COLUMNS (
                    product_id INT PATH '$.id', units INT PATH '$.quantity'
                )) AS line ON TRUE
                WHERE o.currency=? AND o.status <> 'cancelled' AND o.payment_status='paid'
                GROUP BY line.product_id) sales ON sales.product_id=p.id
            $available ORDER BY sales.units DESC, p.id LIMIT 10", [$currency,$currency]);
        $groups['new'] = $this->db->fetchFirstColumn("SELECT p.id $base $available ORDER BY p.created_at DESC,p.id DESC LIMIT 10", [$currency]);
        $groups['rated'] = $this->db->fetchFirstColumn("SELECT p.id $base JOIN shop_review r ON r.product_id=p.id AND r.status='approved'
            $available GROUP BY p.id ORDER BY AVG(r.rating) DESC,COUNT(*) DESC,p.id LIMIT 10", [$currency]);
        $groups['affordable'] = $this->db->fetchFirstColumn("SELECT p.id $base JOIN shop_product_variant v ON v.product_id=p.id AND v.is_active=1 AND v.stock_quantity>0
            WHERE p.published=1 AND c.visible=1 AND p.currency=? GROUP BY p.id ORDER BY MIN(v.price),p.id LIMIT 12", [$currency]);

        foreach (['featured','deal'] as $kind) {
            $groups[$kind] = array_unique(array_column(array_filter($entries, static fn ($entry) => $entry['kind'] === $kind), 'productId'));
        }

        // Load packs, images and reviews once for the union of all six lists.
        $products = $this->catalog->selected(array_unique(array_merge(...array_values($groups))), $request);
        $result = [];

        foreach ($groups as $key => $ids) {
            $result[$key] = [];

            foreach ($ids as $id) {
                if (!isset($products[$id])) {
                    continue;
                }
                $product = $products[$id];

                if ($key === 'affordable') {
                    $product = clone $product;
                    $packs = array_filter($product->variants, static fn ($v) => $v->stockQuantity > 0);
                    usort($packs, static fn ($a, $b) => $a->price <=> $b->price);
                    $pack = $packs[0];
                    $product->variants = $packs;
                    $product->price = $pack->price;
                    $product->variantId = $pack->id;
                    $product->stock = $pack->stockQuantity;
                    $product->unit = $pack->unit;
                    $product->sku = $pack->sku;
                    $product->variantLabel = $pack->label;
                }
                $result[$key][] = $product;
            }
        }
        return $result;
    }
}
