<?php

declare(strict_types=1);

namespace App\Component\ProductVariant;

use App\Component\Shop\Records;
use App\Component\Shop\Transactions;
use App\Component\User\CurrentUser;
use App\Entity\InventoryMovement;
use App\Entity\ProductVariant;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

use function get_object_vars;

final readonly class StockAdjustment
{
    public function __construct(
        private Transactions $transactions,
        private Records $rows,
        private Inventory $inventory,
        private ManagerRegistry $registry,
        private CurrentUser $actor,
    ) {
    }

    public function apply(int $id, string $key, int $delta, string $reason, ?string $note): object
    {
        $this->transactions->lockInventory([$id]);
        $variant = $this->rows->get(ProductVariant::class, $id);
        $movement = $this->findMovement($key);

        if ($movement === null) {
            try {
                $movement = $this->inventory->adjust($variant, $delta, $reason, $note, $key);
            } catch (UniqueConstraintViolationException $exception) {
                $this->transactions->abortWrite();
                $manager = $this->registry->resetManager();
                $movement = $this->findMovement($key) ?? throw $exception;
                $variant = $manager->find(ProductVariant::class, $id);
            }
        }

        if ($movement->variantId !== $id || $movement->quantityDelta !== $delta || $movement->reason !== $reason
            || $movement->note !== $note || $movement->createdBy !== $this->actor->getUser()->getId()) {
            throw new ConflictHttpException('This Idempotency-Key was already used for a different stock adjustment.');
        }

        return $this->buildResult($variant, $movement);
    }

    private function findMovement(string $key): ?InventoryMovement
    {
        return $this->registry->getRepository(InventoryMovement::class)->findOneBy(['idempotencyKey' => $key]);
    }

    private function buildResult(ProductVariant $variant, InventoryMovement $movement): object
    {
        $result = (object) get_object_vars($variant);
        $result->movement = (object) get_object_vars($movement);
        unset($result->movement->idempotencyKey);
        $result->stockBefore = $movement->stockBefore;
        $result->stockAfter = $movement->stockAfter;

        return $result;
    }
}

