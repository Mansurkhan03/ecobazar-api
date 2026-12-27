<?php

declare(strict_types=1);

namespace App\Component\CatalogTransfer;

use App\Component\ProductVariant\Inventory;
use App\Component\Shop\{Catalog,Input,InvalidField,Records};
use App\Entity\{Category,Product,ProductVariant};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use function array_combine;
use function count;
use function ctype_digit;
use function hash;
use function in_array;
use function json_encode;
use function preg_match;
use function property_exists;
use function strtoupper;

final readonly class Transfer
{
    public function __construct(private Sheet $sheet, private Catalog $catalog, private Records $rows, private Inventory $inventory, private EntityManagerInterface $em)
    {
    }

    public function export(Request $request): array
    {
        $query = $request->query;
        $db = $this->em->getConnection();

        if ($query->getBoolean('template')) {
            $category = $db->fetchOne('SELECT MIN(id) FROM shop_category');

            if (!$category) {
                Input::reject('categoryId');
            }
            $items = [['SAMPLE-001','Sample product',$category,12500,$this->catalog->currency(),10,'kg']];
        } else {
            $params = [$query->getString('q')];
            $sql = 'SELECT v.sku,p.name,p.category_id,v.price,p.currency,v.stock_quantity,v.unit FROM shop_product_variant v JOIN shop_product p ON p.id=v.product_id WHERE LOCATE(LOWER(?),LOWER(p.name))>0';
            $status = $query->getString('status');

            if ($status !== '') {
                if (!in_array($status, ['published','unpublished'], true)) {
                    Input::reject('status');
                }
                $sql .= ' AND p.published=?';
                $params[] = (int)($status === 'published');
            }
            $items = $db->fetchAllNumeric($sql.' ORDER BY v.id LIMIT 501', $params);

            if (count($items) > Sheet::LIMIT) {
                Input::reject('rows');
            }
        }
        return ['file' => $this->sheet->write($query->getString('format'), $items)];
    }

    public function process(object $input): array
    {
        $rows = $this->sheet->read(Input::text($input->format ?? null, 'format'), Input::text($input->file ?? null, 'file', 750000));

        if (($rows[0] ?? null) !== Sheet::HEADER || count($rows) < 2) {
            Input::reject('header');
        }
        unset($rows[0]);
        $currency = $this->catalog->currency();
        $errors = $seen = $plans = $before = $products = [];
        $created = 0;

        foreach ($rows as $index => $row) {
            if ($row === ['']) {
                continue;
            }

            try {
                if (count($row) !== count(Sheet::HEADER)) {
                    Input::reject('columns');
                }
                $data = (object)array_combine(Sheet::HEADER, $row);

                foreach (Sheet::HEADER as $field) {
                    $data->$field = Input::text($data->$field, $field);

                    if (preg_match('/[[:cntrl:]]/', $data->$field)) {
                        Input::reject($field);
                    }
                }
                $data->sku = strtoupper($data->sku);

                if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{0,99}$/D', $data->sku) || isset($seen[$data->sku])) {
                    Input::reject('sku');
                }
                $seen[$data->sku] = true;

                foreach (['categoryId','price','stock'] as $field) {
                    if (!ctype_digit($data->$field)) {
                        Input::reject($field);
                    }
                    $data->$field = Input::number((int)$data->$field, $field);
                }

                if (!$this->rows->find(Category::class, $data->categoryId)) {
                    Input::reject('categoryId');
                }
                $variant = $this->em->getRepository(ProductVariant::class)->findOneBy(['sku' => $data->sku]);
                $product = $variant ? $this->rows->get(Product::class, $variant->productId) : null;

                if ($data->currency !== $currency || ($product && $product->currency !== $currency)) {
                    Input::reject('currency');
                }

                if ($product) {
                    $identity = [$data->name,$data->categoryId];

                    if (($products[$product->id] ?? $identity) !== $identity) {
                        Input::reject('name/categoryId');
                    }
                    $products[$product->id] = $identity;
                } else {
                    $created++;
                }
                $before[] = [$variant,$product?->name,$product?->categoryId];
                $plans[] = [$data,$variant,$product];
            } catch (InvalidField $e) {
                $errors[] = ['row' => $index + 1,'field' => $e->field];
            }
        }

        if (!$plans && !$errors) {
            Input::reject('rows');
        }
        $revision = hash('sha256', json_encode([$rows,$before], JSON_THROW_ON_ERROR));
        $apply = property_exists($input, 'revision');

        if ($apply && !$errors) {
            if ($input->revision !== $revision) {
                throw new ConflictHttpException('Catalog changed. Preview again.');
            }

            foreach ($plans as $plan) {
                $this->save(...$plan);
            }
        }
        return ['revision' => $revision,'errors' => $errors,'created' => $created,'updated' => count($plans) - $created,'applied' => $apply && !$errors];
    }

    private function save(object $data, ?ProductVariant $variant, ?Product $product): void
    {
        $product ??= $this->rows->createProduct();
        $product->name = $data->name;
        $product->categoryId = $data->categoryId;

        if (!$variant) {
            $product->description = $data->name;
            $product->currency = $data->currency;
            $product->price = $data->price;
            $product->unit = $data->unit;
            $product->stock = $data->stock;
            $this->rows->save($product);
            $this->inventory->sync($product, (object)['variants' => [(object)['isDefault' => true,'sku' => $data->sku]]], true);
            return;
        }
        $this->inventory->write($product, (object)['price' => $data->price,'unit' => $data->unit], $variant);
        $delta = $data->stock - $variant->stockQuantity;

        if ($delta) {
            $this->inventory->adjust($variant, $delta, 'inventory_count', 'Catalog import');
        }
    }
}
