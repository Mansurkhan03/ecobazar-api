<?php

declare(strict_types=1);

namespace App\Component\AuditLog;

use App\Component\User\CurrentUser;
use App\Entity\{Category,Delivery,DeliveryZone,Media,Page,Product,ProductVariant,PromoCode,Purchase,Refund,ReturnRequest,Review,StoreSettings,User};
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\{PostPersistEventArgs, PreRemoveEventArgs, PreUpdateEventArgs};
use Doctrine\ORM\Events;
use stdClass;
use Symfony\Component\HttpFoundation\RequestStack;

use function array_intersect;
use function array_keys;
use function array_map;
use function array_values;
use function get_object_vars;
use function in_array;
use function json_decode;
use function rawurldecode;
use function str_starts_with;

#[AsDoctrineListener(event:Events::postPersist)]
#[AsDoctrineListener(event:Events::preUpdate)]
#[AsDoctrineListener(event:Events::preRemove)]
final readonly class AuditListener
{
    public function __construct(private RequestStack $requests, private CurrentUser $current, private AuditLogFactory $factory, private AuditLogManager $manager)
    {
    }

    public function postPersist(PostPersistEventArgs $event): void
    {
        $this->record($event->getObject(), 'created');
    }

    public function preRemove(PreRemoveEventArgs $event): void
    {
        $this->record($event->getObject(), 'deleted');
    }

    public function preUpdate(PreUpdateEventArgs $event): void
    {
        $this->record($event->getObject(), 'updated', $event->getEntityChangeSet());
    }

    private function record(object $entity, string $operation, array $diff = []): void
    {
        $request = $this->requests->getMainRequest();

        if ($request === null) {
            if (!$entity instanceof User || $operation === 'deleted') {
                return;
            }

            if ($operation === 'created') {
                $operation = 'updated';
                $diff['roles'] = [['ROLE_USER'], $entity->getRoles()];
            }
        } elseif ($request->isMethodSafe() || !str_starts_with(rawurldecode($request->getPathInfo()), '/api/admin/')) {
            return;
        }
        [$type,$fields] = match(true) {
            $entity instanceof Product => ['product',['price','published','stock','categoryId','imageIds','currency','name','unit','description']],
            $entity instanceof ProductVariant => ['variant',['price','sku','label','unit','stockQuantity','isActive','lowStockThreshold','sortOrder','productId','isDefault']],
            $entity instanceof Purchase => ['order',['status','paymentStatus','carrier','trackingNumber','trackingUrl','shippedAt']],
            $entity instanceof ReturnRequest => ['return_request',['status','itemsJson','inspectionNotes']],
            $entity instanceof Refund => ['refund',['amount','currency','status','provider','completedAt','purchase','providerRefundId']],
            $entity instanceof PromoCode => ['promo_code',['code','discountType','discountValue','maxDiscountAmount','minCartTotal','startsAt','expiresAt','usageLimit','perCustomerLimit','isActive']],
            $entity instanceof StoreSettings => ['store_settings',['paymentMethods','currency','storeName','storeAddress','contactEmail','contactPhone']],
            $entity instanceof User => ['user',['roles']],
            $entity instanceof Review => ['review',['status']],
            $entity instanceof Category => ['category',['visible','name']],
            $entity instanceof DeliveryZone => ['delivery_zone',['name','code','isActive','sortOrder']],
            $entity instanceof Delivery => ['delivery',['enabled','fee','currency','deliveryZoneId','name']],
            $entity instanceof Page => ['page',['published','slug','body','title']],
            $entity instanceof Media => ['media',['created']],
            default => ['',[]],
        };

        if ($fields === []) {
            return;
        }
        $changes = new stdClass();
        $changes->before = new stdClass();
        $changes->after = new stdClass();

        foreach ($fields as $key) {
            if ($operation === 'updated' && !isset($diff[$key])) {
                continue;
            }
            [$old,$new] = $diff[$key] ?? ($operation === 'created' ? [null,$entity->$key] : [$entity->$key,null]);

            if ($old === $new) {
                continue;
            }
            $changes->before->$key = $this->sanitize($key, $old);
            $changes->after->$key = $this->sanitize($key, $new);
        }
        $keys = array_keys(get_object_vars($changes->after));

        if ($type === 'product' && $keys === ['stock'] && $request?->attributes->get('_shop_stock_adjustment') === true) {
            return;
        }

        if ($keys === []) {
            return;
        }
        $row = $this->factory->create($request === null ? null : $this->current->getUser(), $request?->getClientIp());

        if ($entity instanceof User && $row->actorId === $entity->getId()) {
            $row->actorRoles = $changes->before->roles;
        }
        $row->entityType = $type;
        $row->entityId = $entity->getId();
        $row->changes = $changes;

        foreach ($this->getActions($type, $operation, $keys, $changes->after) as $action) {
            $row->action = $action;
            $this->manager->append($row);
        }
    }

    private function sanitize(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($key === 'itemsJson') {
            return array_map(static function ($line) {
                $item = new stdClass();
                $item->orderItem = $line->orderItem;
                $item->quantity = $line->quantity;
                $item->conditionStatus = $line->conditionStatus;
                return $item;
            }, json_decode($value));
        }
        return match($key) {
            'purchase' => $value->getId(),
            'roles' => array_values($value),
            'trackingUrl','providerRefundId','storeAddress','body','description','inspectionNotes','contactPhone','contactEmail' => '[redacted]',
            default => $value,
        };
    }

    private function getActions(string $type, string $operation, array $keys, object $after): array
    {
        $prefix = match($type) {
            'promo_code' => 'promo','return_request' => 'return',default => $type
        };

        if ($operation !== 'updated') {
            return [$prefix.'.'.$operation];
        }
        $actions = [];

        if (in_array('price', $keys, true)) {
            $actions[] = $type.'.price_updated';
        }

        if (in_array('stockQuantity', $keys, true)) {
            $actions[] = 'variant.stock_adjusted';
        }

        if ($type === 'order') {
            if (isset($after->status)) {
                $actions[] = 'order.status_changed';
            }

            if (array_intersect($keys, ['trackingNumber','trackingUrl','carrier']) !== []) {
                $actions[] = 'order.tracking_updated';
            }
        }

        if ($actions !== []) {
            return $actions;
        }
        return [match($type) {
            'user' => 'admin.role_updated',
            'return_request' => 'return.'.(($after->status ?? null) === 'received' ? 'inspected' : ($after->status ?? 'updated')),
            'refund' => 'refund.'.($after->status ?? 'updated'),
            default => $prefix.'.updated',
        }];
    }
}
