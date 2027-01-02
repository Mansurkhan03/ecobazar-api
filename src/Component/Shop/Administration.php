<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Payment\Providers;
use App\Component\ProductVariant\Inventory;
use App\Entity\{Category, Delivery, DeliveryZone, Media, Page, Product, Purchase, Review, StoreSettings};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_column;
use function array_filter;
use function array_map;
use function array_merge;
use function array_unique;
use function count;
use function explode;
use function filter_var;
use function get_object_vars;
use function implode;
use function in_array;
use function is_array;
use function max;
use function mb_strtolower;
use function min;
use function preg_match;
use function property_exists;

final readonly class Administration
{
    public function __construct(private Inventory $inventory, private Records $rows, private Catalog $catalog, private Orders $orders, private Providers $providers, private EntityManagerInterface $em)
    {
    }

    public function type(string $resource): string
    {
        return match ($resource) {
            'categories' => Category::class,
            'products' => Product::class,
            'orders' => Purchase::class,
            'reviews' => Review::class,
            'delivery' => Delivery::class,
            'delivery-zones' => DeliveryZone::class,
            'content' => Page::class,
            default => throw new NotFoundHttpException(),
        };
    }

    public function view(object $row, Request $request, ?array $variants = null): object
    {
        if ($row instanceof Purchase) {
            return $this->orders->view($row);
        }

        $view = (object) get_object_vars($row);
        $view->canDelete = !($row instanceof Product || $row instanceof DeliveryZone || $row instanceof StoreSettings);

        if ($row instanceof Product) {
            $view->variants = $variants ?? $this->inventory->listVariants($row->id);
            $view->images = array_map(fn ($id) => $this->catalog->image($id, $request), $row->imageIds);
        }

        if ($row instanceof Category) {
            $view->image = $row->imageId ? $this->catalog->image($row->imageId, $request) : null;
            $view->slug ??= 'category-'.$row->id;
        }

        if ($row instanceof Review) {
            $view->productName = $this->rows->get(Product::class, $row->productId)->name;
            $view->allowedDecisions = match ($row->status) {
                'approved' => ['reject'], 'rejected' => ['approve'], default => ['approve','reject']
            };
        }

        if ($row instanceof StoreSettings) {
            $view->availablePaymentMethods = $this->providers->list($this->catalog->currency(), 1);
            $view->currency = $this->catalog->currency();
        }

        return $view;
    }

    public function list(string $resource, Request $request): object
    {
        $query = $this->em->createQueryBuilder()->from($this->type($resource), 'r');
        $q = mb_strtolower($request->query->getString('q'));

        if ($q !== '') {
            $field = match ($resource) {
                'orders' => 'r.reference',
                'content' => 'r.title',
                'reviews' => 'product.name',
                default => 'r.name',
            };

            if ($resource === 'reviews') {
                $query->innerJoin(Product::class, 'product', 'WITH', 'product.id = r.productId');
            }
            // LOCATE treats user-supplied % and _ as literal characters.
            $query->andWhere("LOCATE(:needle, LOWER($field)) > 0")->setParameter('needle', $q);
        }

        $filter = $request->query->getString('status');

        if ($filter !== '') {
            [$column, $yes, $no] = match ($resource) {
                'products' => ['published', 'published', 'unpublished'],
                'content' => ['published', 'published', 'draft'],
                'categories' => ['visible', 'visible', 'hidden'],
                'delivery-zones' => ['isActive', 'active', 'inactive'],
                'delivery' => ['enabled', 'enabled', 'disabled'],
                default => ['status', null, null],
            };

            if ($yes !== null && $filter !== $yes && $filter !== $no) {
                return (object) ['items' => [], 'total' => 0];
            }
            $query->andWhere("r.$column = :status")->setParameter('status', $yes === null ? $filter : $filter === $yes);
        }

        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $total = (int) $query->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();

        if ($page - 1 >= $total / $limit) {
            return (object) ['items' => [], 'total' => $total];
        }
        $rows = $query->select('r')->orderBy('r.id', 'ASC')
            ->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        // Warm Doctrine's identity map for the references used by view().
        $variants = [];

        if ($resource === 'products') {
            $variants = $this->inventory->variantsByProduct(array_column($rows, 'id'));
            $ids = array_merge(...array_column($rows, 'imageIds'));

            if ($ids !== []) {
                $this->em->getRepository(Media::class)->findBy(['id' => array_unique($ids)]);
            }
        } elseif ($resource === 'categories') {
            $ids = array_filter(array_column($rows, 'imageId'));

            if ($ids) {
                $this->em->getRepository(Media::class)->findBy(['id' => array_unique($ids)]);
            }
        } elseif ($resource === 'reviews') {
            $this->em->getRepository(Product::class)->findBy(['id' => array_column($rows, 'productId')]);
        }
        $items = array_map(fn ($row) => $this->view($row, $request, $variants[$row->id] ?? []), $rows);
        return (object) ['items' => $items, 'total' => $total];
    }

    public function write(string $resource, Request $request, ?int $id): object
    {
        $fields = match ($resource) {
            'products' => ['name','categoryId','description','price','currency','stock','unit','published','imageIds','tags'],
            'categories' => ['name','visible','slug','sortOrder','isFeatured','imageId'],
            'delivery' => ['name','fee','currency','deliveryZoneId','enabled'],
            'delivery-zones' => ['name','code','sortOrder','isActive'],
            'content' => ['slug','title','body','published'],
            'settings' => ['storeName','contactEmail','contactPhone','storeAddress','paymentMethods','currency'],
            default => throw new NotFoundHttpException(),
        };

        if ($resource === 'delivery') {
            $input = Input::read($request, 'serviceArea', ...$fields);

            if (property_exists($input, 'serviceArea')) {
                if ($input->serviceArea !== '*' || property_exists($input, 'deliveryZoneId')) {
                    Input::reject('serviceArea');
                }

                $input->deliveryZoneId = null;
            }
        } else {
            $input = $resource === 'products' ? Input::read($request, 'variants', ...$fields) : Input::read($request, ...$fields);
        }

        $row = $id !== null ? $this->rows->get($this->type($resource), $id) : match ($resource) {
            'products' => $this->rows->createProduct(),
            'categories' => $this->rows->createCategory(),
            'delivery' => $this->rows->createDelivery(),
            'delivery-zones' => $this->rows->createDeliveryZone(),
            'content' => $this->rows->createPage(),
            'settings' => $this->catalog->settings(),
        };

        foreach ($fields as $field) {
            if (!property_exists($input, $field) && ($request->isMethod('PATCH') || in_array($field, ['imageIds','tags'], true) || ($row instanceof Category && !in_array($field, ['name','visible'], true)))) {
                continue;
            }

            if ($row instanceof Category && $field === 'slug') {
                $slug = $input->slug === '' ? null : Input::text($input->slug, 'slug', 128);

                if ($slug !== null && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) || (preg_match('/^category-[0-9]+$/D', $slug) && $slug !== 'category-'.$row->id))) {
                    Input::reject('slug');
                }
                $row->slug = $slug;
                continue;
            }

            if ($field === 'imageId') {
                $row->imageId = $input->imageId === null ? null : Input::number($input->imageId, 'imageId', 1);

                if ($row->imageId && !$this->rows->find(Media::class, $row->imageId)) {
                    Input::reject('imageId');
                }
                continue;
            }

            if ($field === 'deliveryZoneId') {
                if (!property_exists($input, $field)) {
                    Input::reject($field);
                }

                $row->deliveryZoneId = $this->catalog->activeZoneId($input->deliveryZoneId);
                $row->serviceArea = $row->deliveryZoneId === null ? '*' : $this->rows->get(DeliveryZone::class, $row->deliveryZoneId)->name;
                continue;
            }

            $row->$field = $this->validate($field, $input->$field ?? null);
        }

        if ($row instanceof StoreSettings) {
            foreach ($row->paymentMethods as $code) {
                if (!$this->providers->get($code)->isAvailable($row->currency ?: $this->catalog->currency(), 1)) {
                    Input::reject('paymentMethods');
                }
            }
        }

        if (($row instanceof Product || $row instanceof Delivery) && $row->currency !== $this->catalog->currency()) {
            Input::reject('currency');
        }

        if ($row instanceof Product && $this->rows->find(Category::class, $row->categoryId) === null) {
            Input::reject('categoryId');
        }

        if ($row instanceof DeliveryZone) {
            foreach ($this->rows->list(DeliveryZone::class, 'code', $row->code) as $existing) {
                if ($existing->id !== $row->id) {
                    Input::reject('code');
                }
            }
        }

        $this->rows->save($row);

        if ($row instanceof Product) {
            $this->inventory->sync($row, $input, $id === null);
        }

        return $this->view($row, $request);
    }

    private function validate(string $field, mixed $value): mixed
    {
        if ($field === 'tags') {
            if ($value === '') {
                return '';
            }
            $tags = array_unique(array_filter(array_map('trim', explode(',', mb_strtolower(Input::text($value, 'tags')))), 'strlen'));

            if (count($tags) > 20) {
                Input::reject('tags');
            }
            return implode(',', $tags);
        }

        if ($field === 'paymentMethods' || $field === 'imageIds') {
            if (!is_array($value) || count($value) > 24) {
                Input::reject($field);
            }

            foreach ($value as $entry) {
                if ($field === 'paymentMethods') {
                    $this->providers->get(Input::text($entry, $field));
                } elseif ($this->rows->find(Media::class, Input::number($entry, $field, 1)) === null) {
                    Input::reject($field);
                }
            }

            if (count(array_unique($value)) !== count($value)) {
                Input::reject($field);
            }

            return $value;
        }

        if (in_array($field, ['published','enabled','visible','isActive','isFeatured'], true)) {
            return Input::flag($value, $field);
        }

        if (in_array($field, ['categoryId','stock','price','fee','sortOrder'], true)) {
            return Input::number($value, $field);
        }

        if ($field === 'storeAddress' && $value === '') {
            return '';
        }

        $text = Input::text($value, $field, in_array($field, ['description','body'], true) ? 60000 : 255);

        if ($field === 'code' && preg_match('/^[A-Z0-9_-]{1,64}$/D', $text) !== 1) {
            Input::reject($field);
        }

        if ($field === 'currency' && preg_match('/^[A-Z]{3}$/D', $text) !== 1) {
            Input::reject($field);
        }

        if ($field === 'slug' && !in_array($text, ['contact','faq','delivery','returns','privacy'], true)) {
            Input::reject($field);
        }

        if ($field === 'contactEmail' && filter_var($text, FILTER_VALIDATE_EMAIL) === false) {
            Input::reject($field);
        }

        return $text;
    }

    public function delete(string $resource, int $id): void
    {
        if (!in_array($resource, ['categories','delivery','content','reviews'], true)) {
            throw new ConflictHttpException('Deletion is unavailable.');
        }

        if ($resource === 'categories' && $this->rows->list(Product::class, 'categoryId', $id) !== []) {
            throw new ConflictHttpException('Products still use this category.');
        }

        $this->rows->remove($this->rows->get($this->type($resource), $id));
    }
}

