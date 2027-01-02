<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use App\Component\Media\ResponsiveImages;
use App\Component\ProductVariant\Inventory;
use App\Entity\Category;
use App\Entity\DeliveryZone;
use App\Entity\Media;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\StoreSettings;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_column;
use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function get_object_vars;
use function in_array;
use function max;
use function mb_strtolower;
use function min;
use function preg_match;
use function str_starts_with;
use function trim;
use function usort;

final readonly class Catalog
{
    public function __construct(private Inventory $inventory, public Records $rows, private ParameterGetter $parameters, private Connection $database)
    {
    }

    public function currency(): string
    {
        return $this->settings()->currency ?: $this->parameters->getString('shop.currency');
    }

    public function settings(): StoreSettings
    {
        $list = $this->rows->list(StoreSettings::class);

        if ($list !== []) {
            return $list[0];
        }

        $settings = $this->rows->createStoreSettings();
        $settings->storeName = 'Ecobazar';
        $settings->paymentMethods = ['cash'];
        return $settings;
    }

    public function deliveryZones(): array
    {
        return $this->database->fetchAllAssociative('SELECT id, code, name FROM shop_delivery_zone WHERE is_active = 1 ORDER BY sort_order, id');
    }

    public function activeZoneId(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $id = Input::number($value, 'deliveryZoneId', 1);

        if ($this->rows->find(DeliveryZone::class, $id)?->isActive !== true) {
            Input::reject('deliveryZoneId');
        }

        return $id;
    }

    public function categories(): array
    {
        return array_map(fn ($c) => $c->name, $this->rows->list(Category::class, 'visible', true));
    }

    public function categoryCards(Request $request): array
    {
        $categories = $this->rows->list(Category::class, 'visible', true);
        usort($categories, static fn ($a, $b) => [$a->sortOrder, $a->id] <=> [$b->sortOrder, $b->id]);
        $images = $this->images(array_column($categories, 'imageId'), $request);

        return array_map(static fn ($row) => (object) [
            ...get_object_vars($row),
            'slug' => $row->slug ?? 'category-'.$row->id,
            'image' => $images[$row->imageId] ?? null,
        ], $categories);
    }

    public function isPublic(Product $product): bool
    {
        return $product->published && $product->currency === $this->currency() && $this->rows->find(Category::class, $product->categoryId)?->visible === true;
    }

    public function product(int $id): Product
    {
        $product = $this->rows->get(Product::class, $id);

        if (!$this->isPublic($product)) {
            throw new NotFoundHttpException('Product unavailable.');
        }

        return $product;
    }

    public function project(Product $product, Request $request): object
    {
        $category = $this->rows->get(Category::class, $product->categoryId);
        return $this->projectProducts([$product], [$product->id => $category->name], $request)[0];
    }

    private function projectProducts(array $products, array $categoryByProduct, Request $request, ?int $minimum = null, ?int $maximum = null): array
    {
        $ids = array_keys($categoryByProduct);
        $variants = $this->inventory->variantsByProduct($ids, true);
        $reviews = [];

        foreach ($this->rows->matching(Review::class, ['productId' => $ids, 'status' => 'approved']) as $review) {
            $reviews[$review->productId][] = $review;
        }

        $imageIds = array_unique(array_merge(...array_column($products, 'imageIds')));
        $urls = $sources = [];

        if ($imageIds !== []) {
            foreach ($this->rows->matching(Media::class, ['id' => $imageIds]) as $media) {
                $urls[$media->id] = $this->imageUrl($media, $request);
                $sources[$media->id] = ResponsiveImages::sources($this->parameters->getString('shop.media').'/'.$media->filename, $urls[$media->id]);
            }
        }

        // The page query determines offer order, independent of ORM hydration order.
        $byId = array_column($products, null, 'id');
        $items = [];

        foreach ($categoryByProduct as $id => $category) {
            $product = $byId[$id] ?? throw new NotFoundHttpException('Product unavailable.');
            $images = array_map(static fn ($key) => $urls[$key] ?? throw new NotFoundHttpException('Record unavailable.'), $product->imageIds);
            $packs = $variants[$id] ?? [];

            if ($minimum !== null || $maximum !== null) {
                $packs = array_values(array_filter($packs, static fn ($pack) => $pack->stockQuantity > 0
                    && ($minimum === null || $pack->price >= $minimum)
                    && ($maximum === null || $pack->price <= $maximum)));
            }

            $item = $this->view($product, $category, $images, $packs, $reviews[$id] ?? []);
            $sets = array_map(static fn ($key) => $sources[$key] ?: null, $product->imageIds);

            if (array_filter($sets)) {
                $item->imageSources = $sets;
            }
            $items[] = $item;
        }

        return $items;
    }

    private function view(Product $product, string $category, array $images, array $variants, array $reviews): object
    {
        $result = (object) get_object_vars($product);
        unset($result->imageIds);
        $result->variants = $variants;

        $offer = $result->variants[0] ?? null;

        foreach ($result->variants as $variant) {
            if ($variant->stockQuantity > 0) {
                $offer = $variant;
                break;
            }
        }

        $result->stock = $offer?->stockQuantity ?? 0;

        if ($offer !== null) {
            $result->variantId = $offer->id;
            $result->variantLabel = $offer->label;
            $result->sku = $offer->sku;
            $result->price = $offer->price;
            $result->unit = $offer->unit;
        }

        $result->category = $category;
        $result->images = $images;
        $result->reviews = [];
        $sum = 0;

        foreach ($reviews as $review) {
            $item = new stdClass();
            $item->author = $review->author;
            $item->rating = $review->rating;
            $item->comment = $review->comment;
            $result->reviews[] = $item;
            $sum += $review->rating;
        }

        $result->rating = $result->reviews === [] ? null : $sum / count($result->reviews);
        return $result;
    }

    public function image(int $id, Request $request): object
    {
        return $this->mediaView($this->rows->get(Media::class, $id), $request);
    }

    public function images(array $ids, Request $request): array
    {
        $ids = array_unique(array_filter($ids));
        $images = [];

        if ($ids !== []) {
            foreach ($this->rows->matching(Media::class, ['id' => $ids]) as $media) {
                $images[$media->id] = $this->mediaView($media, $request);
            }
        }
        return $images;
    }

    private function mediaView(Media $media, Request $request): object
    {
        $result = new stdClass();
        $result->id = $media->id;

        if (str_starts_with($request->getPathInfo(), '/api/admin/')) {
            $result->inLibrary = $media->inLibrary;
        }
        $result->url = $this->imageUrl($media, $request);
        $sources = ResponsiveImages::sources($this->parameters->getString('shop.media').'/'.$media->filename, $result->url);

        if ($sources) {
            $result->sources = $sources;
        }
        return $result;
    }

    private function imageUrl(Media $media, Request $request): string
    {
        $origin = $this->parameters->getString('shop.media_origin');
        return ($origin !== '' ? $origin : $request->getSchemeAndHttpHost()) . $request->getBasePath() . '/uploads/' . $media->filename;
    }

    private function priceBound(Request $request, string $field): ?int
    {
        if (!$request->query->has($field)) {
            return null;
        }

        $raw = $request->query->getString($field);

        if (!preg_match('/^[0-9]{1,10}$/D', $raw)) {
            Input::reject($field);
        }

        return Input::number((int) $raw, $field, 0, 2147483647);
    }

    public function selected(array $ids, Request $request): array
    {
        if (!$ids) {
            return [];
        }
        $categories = array_column($this->database->fetchAllAssociative(
            'SELECT p.id,c.name FROM shop_product p JOIN shop_category c ON c.id=p.category_id
             WHERE p.id IN (?) AND p.published=1 AND c.visible=1 AND p.currency=?
             AND EXISTS (SELECT 1 FROM shop_product_variant v WHERE v.product_id=p.id AND v.is_active=1 AND v.stock_quantity>0)',
            [array_values($ids), $this->currency()],
            [ArrayParameterType::INTEGER, ParameterType::STRING],
        ), 'name', 'id');

        if (!$categories) {
            return [];
        }
        $products = $this->rows->matching(Product::class, ['id' => array_keys($categories)]);
        return array_column($this->projectProducts($products, $categories, $request), null, 'id');
    }

    private function related(Request $request): object
    {
        $id = $this->priceBound($request, 'relatedTo');
        $source = $this->product($id);
        $tags = array_filter(explode(',', $source->tags), 'strlen');
        $score = '(p.category_id = ?)';

        foreach ($tags as $tag) {
            $score .= ' + (FIND_IN_SET(?, p.tags)>0)';
        }
        $ids = $this->database->fetchFirstColumn(
            "SELECT p.id, $score AS relevance
            FROM shop_product p JOIN shop_category c ON c.id=p.category_id
            WHERE p.id<>? AND p.published=1 AND c.visible=1 AND p.currency=?
            AND EXISTS (SELECT 1 FROM shop_product_variant v WHERE v.product_id=p.id AND v.is_active=1 AND v.stock_quantity>0)
            HAVING relevance>0 ORDER BY relevance DESC, (p.category_id=?) DESC, p.id LIMIT 4",
            [$source->categoryId,...array_values($tags),$id,$this->currency(),$source->categoryId]
        );
        $products = $this->selected($ids, $request);
        $items = [];

        foreach ($ids as $key) {
            if (isset($products[$key])) {
                $items[] = $products[$key];
            }
        }
        return (object)['items' => $items,'total' => count($items)];
    }

    public function search(Request $request): object
    {
        if ($request->query->has('relatedTo')) {
            return $this->related($request);
        }
        $category = $request->query->getString('category');
        $term = mb_strtolower(trim($request->query->getString('q')));
        $minimum = $this->priceBound($request, 'minPrice');
        $maximum = $this->priceBound($request, 'maxPrice');

        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            Input::reject('maxPrice');
        }

        $stock = $request->query->getString('inStock', '0');

        $rating = $request->query->getString('minRating');
        $facets = $request->query->getString('facets', '0');

        if ($request->query->has('minRating') && !preg_match('/^[1-5]$/D', $rating)) {
            Input::reject('minRating');
        }

        if (!in_array($facets, ['0', '1'], true)) {
            Input::reject('facets');
        }

        if ($stock !== '0' && $stock !== '1') {
            Input::reject('inStock');
        }

        // Pick one matching pack before counting and paging, in the same order as Inventory.
        $offer = 'SELECT v.price FROM shop_product_variant v
            WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock_quantity > 0';
        $bounds = [];

        if ($minimum !== null) {
            $offer .= ' AND v.price >= ?';
            $bounds[] = $minimum;
        }

        if ($maximum !== null) {
            $offer .= ' AND v.price <= ?';
            $bounds[] = $maximum;
        }

        $offer .= ' ORDER BY v.is_default DESC, v.sort_order, v.id LIMIT 1';
        $source = ' FROM shop_product p JOIN shop_category c ON c.id = p.category_id';
        $visible = ' WHERE p.published = 1 AND c.visible = 1 AND p.currency = ?';
        $conditions = $source . $visible;
        $parameters = [$this->currency()];

        $result = new stdClass();

        if ($facets === '1') {
            // Global bounds stay stable as the user changes filters or pages.
            $stats = $this->database->fetchAllAssociative(
                'SELECT c.name, COUNT(DISTINCT p.id) AS products, MAX(v.price) AS ceiling' . $source
                . ' LEFT JOIN shop_product_variant v ON v.product_id = p.id AND v.is_active = 1 AND v.stock_quantity > 0'
                . $visible . ' GROUP BY c.name',
                $parameters,
            );
            $result->categoryCounts = new stdClass();
            $result->priceCeiling = 0;

            foreach ($stats as $row) {
                $result->categoryCounts->{$row['name']} = (int) $row['products'];
                $result->priceCeiling = max($result->priceCeiling, (int) $row['ceiling']);
            }
        }

        if ($rating !== '') {
            $conditions .= " AND (SELECT AVG(r.rating) FROM shop_review r WHERE r.product_id = p.id AND r.status = 'approved') >= ?";
            $parameters[] = (int) $rating;
        }

        if ($stock === '1' || $bounds !== []) {
            $conditions .= ' AND (' . $offer . ') IS NOT NULL';
            $parameters = array_merge($parameters, $bounds);
        }

        if ($term !== '') {
            $conditions .= ' AND LOCATE(?, LOWER(p.name)) > 0';
            $parameters[] = $term;
        }

        if ($request->query->has('categoryId')) {
            $value = $request->query->getString('categoryId');

            if (!preg_match('/^[1-9][0-9]{0,9}$/D', $value)) {
                Input::reject('categoryId');
            }
            $conditions .= ' AND c.id = ?';
            $parameters[] = Input::number((int) $value, 'categoryId', 1, 2147483647);
        } elseif ($category !== '') {
            $conditions .= ' AND c.name = ?';
            $parameters[] = $category;
        }

        $result->total = (int) $this->database->fetchOne('SELECT COUNT(*)' . $conditions, $parameters);
        $select = 'SELECT p.id, c.name AS category';
        $order = 'p.id';

        if ($request->query->getString('sort') === 'price') {
            $select .= ', (' . $offer . ') AS offer_price';
            $parameters = array_merge($bounds, $parameters);
            $order = 'offer_price IS NULL, offer_price, p.id';
        }

        $page = min(1000000000, max(1, $request->query->getInt('page', 1)));
        $sql = $select . $conditions . ' ORDER BY ' . $order . ' LIMIT 12 OFFSET ' . (($page - 1) * 12);
        $categories = array_column($this->database->fetchAllAssociative($sql, $parameters), 'category', 'id');
        $result->items = [];

        if ($categories !== []) {
            $products = $this->rows->matching(Product::class, ['id' => array_keys($categories)]);
            $result->items = $this->projectProducts($products, $categories, $request, $minimum, $maximum);
        }

        return $result;
    }
}

