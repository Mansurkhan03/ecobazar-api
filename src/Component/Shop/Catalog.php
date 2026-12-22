<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use App\Component\ProductVariant\Inventory;
use App\Entity\Category;
use App\Entity\DeliveryZone;
use App\Entity\Media;
use App\Entity\Product;
use App\Entity\Review;
use App\Entity\StoreSettings;
use Doctrine\DBAL\Connection;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_map;
use function count;
use function get_object_vars;
use function max;
use function mb_strtolower;
use function min;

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
        $view = clone $product;
        $result = (object) get_object_vars($view);
        unset($result->imageIds, $result->categoryId);
        $result->variants = $this->inventory->listVariants($product->id, true);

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

        $result->category = $this->rows->get(Category::class, $product->categoryId)->name;
        $result->images = array_map(fn ($id) => $this->image($id, $request)->url, $product->imageIds);
        $result->reviews = [];
        $sum = 0;

        foreach ($this->rows->list(Review::class, 'productId', $product->id) as $review) {
            if ($review->status === 'approved') {
                $item = new stdClass();
                $item->author = $review->author;
                $item->rating = $review->rating;
                $item->comment = $review->comment;
                $result->reviews[] = $item;
                $sum += $review->rating;
            }
        }

        $result->rating = $result->reviews === [] ? null : $sum / count($result->reviews);
        return $result;
    }

    public function image(int $id, Request $request): object
    {
        $media = $this->rows->get(Media::class, $id);
        $result = new stdClass();
        $result->id = $media->id;
        $origin = $this->parameters->getString('shop.media_origin');
        $result->url = ($origin !== '' ? $origin : $request->getSchemeAndHttpHost()) . $request->getBasePath() . '/uploads/' . $media->filename;
        return $result;
    }

    public function search(Request $request): object
    {
        $category = $request->query->getString('category');
        $term = mb_strtolower($request->query->getString('q'));
        $conditions = ' FROM shop_product p JOIN shop_category c ON c.id = p.category_id WHERE p.published = 1 AND c.visible = 1 AND p.currency = ?';
        $parameters = [$this->currency()];

        if ($term !== '') {
            $conditions .= ' AND LOCATE(?, LOWER(p.name)) > 0';
            $parameters[] = $term;
        }

        if ($category !== '') {
            $conditions .= ' AND c.name = ?';
            $parameters[] = $category;
        }

        $result = new stdClass();
        $result->total = (int) $this->database->fetchOne('SELECT COUNT(*)' . $conditions, $parameters);
        $select = 'SELECT p.id';
        $order = 'p.id';

        if ($request->query->getString('sort') === 'price') {
            $select .= ', (SELECT v.price FROM shop_product_variant v
                WHERE v.product_id = p.id AND v.is_active = 1 AND v.stock_quantity > 0
                ORDER BY v.is_default DESC, v.sort_order, v.id LIMIT 1) AS offer_price';
            $order = 'offer_price IS NULL, offer_price, p.id';
        }

        $page = min(1000000000, max(1, $request->query->getInt('page', 1)));
        $sql = $select . $conditions . ' ORDER BY ' . $order . ' LIMIT 12 OFFSET ' . (($page - 1) * 12);
        $result->items = [];

        foreach ($this->database->fetchFirstColumn($sql, $parameters) as $id) {
            $result->items[] = $this->project($this->rows->get(Product::class, (int) $id), $request);
        }

        return $result;
    }
}

