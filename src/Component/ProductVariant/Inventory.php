<?php

declare(strict_types=1);

namespace App\Component\ProductVariant;

use App\Component\InventoryMovement\InventoryMovementFactory;
use App\Component\InventoryMovement\InventoryMovementManager;
use App\Component\Notification\Alerts;
use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Component\User\CurrentUser;
use App\Entity\InventoryMovement;
use App\Entity\Product;
use App\Entity\ProductVariant;
use Doctrine\ORM\EntityManagerInterface;
use stdClass;

use function bin2hex;
use function in_array;
use function is_array;
use function is_object;
use function preg_match;
use function property_exists;
use function random_bytes;
use function strtoupper;
use function time;

final readonly class Inventory
{
    public function __construct(
        private EntityManagerInterface $em,
        private Records $rows,
        private CurrentUser $actor,
        private ProductVariantFactory $factory,
        private ProductVariantManager $manager,
        private InventoryMovementFactory $events,
        private InventoryMovementManager $ledger,
        private Alerts $alerts,
    ) {
    }

    public function listVariants(int $productId, bool $activeOnly = false): array
    {
        return $this->variantsByProduct([$productId], $activeOnly)[$productId] ?? [];
    }

    public function variantsByProduct(array $ids, bool $activeOnly = false): array
    {
        $query = $this->em->createQueryBuilder()->select('v')->from(ProductVariant::class, 'v')
            ->where('v.productId IN (:ids)')->setParameter('ids', $ids);

        if ($activeOnly) {
            $query->andWhere('v.isActive = true');
        }

        $variants = $query->orderBy('v.isDefault', 'DESC')->addOrderBy('v.sortOrder')->addOrderBy('v.id')->getQuery()->getResult();
        $grouped = [];

        foreach ($variants as $variant) {
            $grouped[$variant->productId][] = $variant;
        }
        return $grouped;
    }

    public function resolve(int $productId, ?int $id = null): ProductVariant
    {
        $variant = $id === null ? $this->em->getRepository(ProductVariant::class)->findOneBy(['productId' => $productId, 'isDefault' => true]) : $this->rows->get(ProductVariant::class, $id);

        if ($variant === null || $variant->productId !== $productId) {
            Input::reject('variantId');
        }

        return $variant;
    }

    public function sync(Product $product, object $input, bool $new): void
    {
        $options = $input->variants ?? [];

        if (!is_array($options)) {
            Input::reject('variants');
        }

        $primary = null;
        $others = [];

        foreach ($options as $option) {
            if (!is_object($option) || ($new && isset($option->id))) {
                Input::reject('variants');
            }

            if (($option->isDefault ?? false) === true) {
                if ($primary !== null) {
                    Input::reject('isDefault');
                }

                $primary = $option;
            } else {
                $others[] = $option;
            }
        }

        $primary ??= new stdClass();
        $default = $new ? null : $this->resolve($product->id);

        if (isset($primary->id) && $primary->id !== $default?->id) {
            Input::reject('id');
        }

        $primary->price = $product->price;
        $primary->unit = $product->unit;
        $primary->label ??= $default?->label ?? $product->unit;
        $primary->sku ??= $default?->sku ?? $this->generateSku($product->id);
        $variant = $this->write($product, $primary, $default, true);

        if (!$new && isset($input->stock) && $input->stock !== $variant->stockQuantity) {
            $this->adjust($variant, $input->stock - $variant->stockQuantity, 'inventory_count', 'Product editor');
        }

        foreach ($others as $option) {
            $existing = isset($option->id) ? $this->resolve($product->id, Input::number($option->id, 'id', 1)) : null;

            if ($existing?->isDefault === true) {
                Input::reject('id');
            }

            $this->write($product, $option, $existing);
        }
    }

    private function generateSku(int $id): string
    {
        $sku = 'ECO-' . $id;

        while ($this->em->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]) !== null) {
            $sku = 'ECO-' . $id . '-' . bin2hex(random_bytes(4));
        }

        return $sku;
    }

    public function seedDefault(Product $product): void
    {
        $this->saveVariant($product, (object) [
            'sku' => $this->generateSku($product->id),
            'label' => $product->unit,
            'price' => $product->price,
            'unit' => $product->unit,
        ], null, true, null);
    }

    public function write(Product $product, object $data, ?ProductVariant $existing = null, bool $primary = false): ProductVariant
    {
        return $this->saveVariant($product, $data, $existing, $primary, $this->actor->getUser()->getId());
    }

    private function saveVariant(Product $product, object $data, ?ProductVariant $existing, bool $primary, ?int $actorId): ProductVariant
    {
        if ($existing !== null && property_exists($data, 'stockQuantity')) {
            Input::reject('stockQuantity');
        }

        $v = $existing ?? $this->factory->create();
        $v->productId = $product->id;
        $v->isDefault = $existing?->isDefault ?? $primary;
        $sku = strtoupper(Input::text($data->sku ?? $v->sku ?? null, 'sku', 100));

        if (1 !== preg_match('/^[A-Z0-9][A-Z0-9._-]*$/D', $sku)) {
            Input::reject('sku');
        }

        $other = $this->em->getRepository(ProductVariant::class)->findOneBy(['sku' => $sku]);

        if ($other !== null && $other !== $v) {
            Input::reject('sku');
        }

        $v->sku = $sku;
        $v->label = Input::text($data->label ?? $v->label ?? null, 'label');
        $v->unit = Input::text($data->unit ?? $v->unit ?? $product->unit, 'unit');
        $v->price = Input::number($data->price ?? $v->price ?? null, 'price');
        $v->sortOrder = Input::number($data->sortOrder ?? $v->sortOrder ?? 0, 'sortOrder');
        $v->isActive = Input::flag($data->isActive ?? $v->isActive ?? true, 'isActive');
        $threshold = property_exists($data, 'lowStockThreshold') ? $data->lowStockThreshold : ($v->lowStockThreshold ?? null);
        $v->lowStockThreshold = $threshold === null ? null : Input::number($threshold, 'lowStockThreshold');
        $v->stockQuantity ??= 0;

        if ($v->isDefault) {
            $product->price = $v->price;
            $product->unit = $v->unit;
        }

        $this->manager->save($v, true);

        if ($existing === null) {
            $opening = $primary ? $product->stock : Input::number($data->stockQuantity ?? 0, 'stockQuantity');
            $this->move($v, $opening, 'initial_stock', 'product', $product->id, $actorId);
        }

        return $v;
    }

    public function adjust(ProductVariant $variant, int $delta, string $reason, ?string $note, ?string $key = null): InventoryMovement
    {
        if ($delta === 0 || !in_array($reason, ['manual_restock', 'damaged_writeoff', 'inventory_count', 'manual_adjustment'], true)
            || ($reason === 'manual_restock' && $delta < 0) || ($reason === 'damaged_writeoff' && $delta > 0)) {
            Input::reject('quantityDelta');
        }

        return $this->move($variant, $delta, $reason, 'admin_adjustment', $variant->id, $this->actor->getUser()->getId(), $note, $key);
    }

    public function move(ProductVariant $variant, int $delta, string $reason, string $type, int $reference, ?int $actor = null, ?string $note = null, ?string $key = null): InventoryMovement
    {
        $entry = $this->events->create();
        $entry->stockBefore = $variant->stockQuantity;
        $entry->stockAfter = Input::number($entry->stockBefore + $delta, 'quantityDelta');
        $entry->quantityDelta = $delta;
        $entry->productId = $variant->productId;
        $entry->variantId = $variant->id;
        $entry->sku = $variant->sku;
        $entry->reason = $reason;
        $entry->referenceType = $type;
        $entry->referenceId = $reference;
        $entry->createdAt = time();
        $entry->createdBy = $actor;
        $entry->note = $note;
        $entry->idempotencyKey = $key;
        $variant->stockQuantity = $entry->stockAfter;

        if ($variant->isDefault) {
            $this->rows->get(Product::class, $variant->productId)->stock = $entry->stockAfter;
        }

        $this->ledger->save($entry, true);
        $threshold = $variant->lowStockThreshold ?? 5;

        if ($variant->isActive && $entry->stockBefore > $threshold && $entry->stockAfter <= $threshold) {
            $this->alerts->stock($entry, $this->rows->get(Product::class, $variant->productId)->name);
        }

        return $entry;
    }
}

