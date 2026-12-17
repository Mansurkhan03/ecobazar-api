<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Core\ParameterGetter;
use App\Component\ProductVariant\Inventory;
use App\Entity\Category;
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

        if (($result->variants[0]->isDefault ?? false) === false) {
            $result->stock = 0;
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
        $order = $request->query->getString('sort') === 'price' ? 'p.price, p.id' : 'p.id';
        $page = min(1000000000, max(1, $request->query->getInt('page', 1)));
        $sql = 'SELECT p.id' . $conditions . ' ORDER BY ' . $order . ' LIMIT 12 OFFSET ' . (($page - 1) * 12);
        $result->items = [];

        foreach ($this->database->fetchFirstColumn($sql, $parameters) as $id) {
            $result->items[] = $this->project($this->rows->get(Product::class, (int) $id), $request);
        }

        return $result;
    }
}

