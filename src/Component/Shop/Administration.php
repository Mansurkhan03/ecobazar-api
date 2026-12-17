<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Payment\Providers;
use App\Component\ProductVariant\Inventory;
use App\Entity\{Category, Delivery, Media, Page, Product, Purchase, Review, StoreSettings};
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_map;
use function array_slice;
use function array_unique;
use function count;
use function filter_var;
use function get_object_vars;
use function in_array;
use function is_array;
use function max;
use function mb_strtolower;
use function min;
use function preg_match;
use function property_exists;
use function str_contains;

final readonly class Administration
{
    public function __construct(private Inventory $inventory, private Records $rows, private Catalog $catalog, private Orders $orders, private Providers $providers)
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
            'content' => Page::class,
            default => throw new NotFoundHttpException(),
        };
    }

    public function view(object $row, Request $request): object
    {
        if ($row instanceof Purchase) {
            return $this->orders->view($row);
        }

        $view = (object) get_object_vars($row);
        $view->canDelete = !($row instanceof Product || $row instanceof StoreSettings);

        if ($row instanceof Product) {
            $view->variants = $this->inventory->listVariants($row->id);
            $view->images = array_map(fn ($id) => $this->catalog->image($id, $request), $row->imageIds);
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
        $items = [];
        $q = mb_strtolower($request->query->getString('q'));
        $filter = $request->query->getString('status');

        foreach ($this->rows->list($this->type($resource)) as $row) {
            $view = $this->view($row, $request);
            $name = $view->name ?? $view->reference ?? $view->productName ?? $view->title ?? '';
            $status = match ($resource) {
                'products' => $row->published ? 'published' : 'unpublished',
                'content' => $row->published ? 'published' : 'draft',
                'categories' => $row->visible ? 'visible' : 'hidden',
                'delivery' => $row->enabled ? 'enabled' : 'disabled',
                default => $row->status,
            };

            if (str_contains(mb_strtolower($name), $q) && ($filter === '' || $status === $filter)) {
                $items[] = $view;
            }
        }

        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $result = new stdClass();
        $result->items = array_slice($items, ($page - 1) * $limit, $limit);
        $result->total = count($items);
        return $result;
    }

    public function write(string $resource, Request $request, ?int $id): object
    {
        $fields = match ($resource) {
            'products' => ['name','categoryId','description','price','currency','stock','unit','published','imageIds'],
            'categories' => ['name','visible'],
            'delivery' => ['name','fee','currency','serviceArea','enabled'],
            'content' => ['slug','title','body','published'],
            'settings' => ['storeName','contactEmail','contactPhone','paymentMethods','currency'],
            default => throw new NotFoundHttpException(),
        };
        $input = $resource === 'products' ? Input::read($request, 'variants', ...$fields) : Input::read($request, ...$fields);
        $row = $id !== null ? $this->rows->get($this->type($resource), $id) : match ($resource) {
            'products' => $this->rows->createProduct(),
            'categories' => $this->rows->createCategory(),
            'delivery' => $this->rows->createDelivery(),
            'content' => $this->rows->createPage(),
            'settings' => $this->catalog->settings(),
        };

        foreach ($fields as $field) {
            if (!property_exists($input, $field) && ($request->isMethod('PATCH') || $field === 'imageIds')) {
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

        $this->rows->save($row);

        if ($row instanceof Product) {
            $this->inventory->sync($row, $input, $id === null);
        }

        return $this->view($row, $request);
    }

    private function validate(string $field, mixed $value): mixed
    {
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

        if (in_array($field, ['published','enabled','visible'], true)) {
            return Input::flag($value, $field);
        }

        if (in_array($field, ['categoryId','stock','price','fee'], true)) {
            return Input::number($value, $field);
        }

        $text = Input::text($value, $field, in_array($field, ['description','body'], true) ? 60000 : 255);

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

