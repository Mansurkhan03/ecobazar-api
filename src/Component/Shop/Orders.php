<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Notification\Alerts;
use App\Component\Payment\PaymePaymentProvider;
use App\Component\Payment\Providers;
use App\Component\PaymentTransaction\Ledger;
use App\Component\ProductVariant\Inventory;
use App\Component\PromoCode\Promotions;
use App\Component\Purchase\OrderHistory;
use App\Component\Purchase\OrderStatusChanged;
use App\Component\Purchase\Shipment;
use App\Component\Quote\QuoteRevision;
use App\Entity\Delivery;
use App\Entity\DeliveryZone;
use App\Entity\Product;
use App\Entity\PromoCode;
use App\Entity\Purchase;
use App\Entity\Quote;
use App\Entity\User;
use stdClass;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function bin2hex;
use function get_object_vars;
use function hash;
use function in_array;
use function json_decode;
use function json_encode;
use function random_bytes;
use function time;

final readonly class Orders
{
    public function __construct(private Alerts $alerts, private RequestStack $requests, private Promotions $promotions, private Inventory $inventory, private Catalog $catalog, private Records $rows, private Carts $carts, private Providers $providers, private OrderHistory $history, private Transactions $transactions, private PaymePaymentProvider $payme, private Ledger $ledger)
    {
    }

    public function calculate(User $user, ?int $zoneId, int $delivery, string $payment, ?string $code): object
    {
        $result = new stdClass();
        $result->deliveryZoneId = $this->catalog->activeZoneId($zoneId);
        $result->deliveryZoneName = $zoneId === null ? null : $this->rows->get(DeliveryZone::class, $zoneId)->name;
        $result->currency = $this->catalog->currency();
        $result->deliveries = [];
        $result->payments = [];
        $result->delivery = '';
        $result->payment = '';
        $result->deliveryMethod = '';
        $result->deliveryFee = 0;
        $result->items = [];
        $result->lines = [];
        $result->total = 0;

        foreach ($this->carts->lines('u:' . $user->getId()) as $line) {
            $p = $this->rows->get(Product::class, $line->productId);

            $variant = $this->inventory->resolve($p->id, $line->variantId);

            if (!$variant->isActive || !$this->catalog->isPublic($p) || $line->quantity > $variant->stockQuantity || $p->currency !== $result->currency) {
                throw new ConflictHttpException('Cart availability changed. Update your cart.');
            }

            $item = new stdClass();
            $item->productId = $item->id = $p->id;
            $item->title = $item->name = $p->name;
            $item->orderItem = $variant->isDefault ? $p->id : -$variant->id;
            $item->variantId = $variant->id;
            $item->sku = $variant->sku;
            $item->variantLabel = $variant->label;
            $item->quantity = $line->quantity;
            $item->unitPrice = $item->price = $variant->price;
            $item->lineTotal = $item->amount = $item->unitPrice * $item->quantity;
            $result->items[] = $item;
            $result->lines[] = $this->line($p->name . ' · ' . $variant->label . ' × ' . $line->quantity, $item->amount);
            $result->total += $item->lineTotal;
        }

        if ($result->items === []) {
            throw new ConflictHttpException('Your cart is empty.');
        }

        if ($result->total > 9007199254740991) {
            throw new ConflictHttpException('Cart subtotal exceeds the supported maximum.');
        }

        $result->subtotal = $result->subtotalBeforeDiscount = $result->total;
        $result->promoCode = $code;
        $result->promoCodeId = null;
        $result->discountAmount = 0;

        if ($code !== null) {
            $promo = $this->promotions->findEligible($code, $user->getId(), $result->total);
            $result->promoCodeId = $promo->id;
            $result->discountAmount = $this->promotions->discount($promo, $result->total);
            $result->total -= $result->discountAmount;
            $result->lines[] = $this->line('Discount (' . $code . ')', -$result->discountAmount);
        }

        foreach ($this->rows->list(Delivery::class, 'enabled', true) as $method) {
            if ($method->currency !== $result->currency || ($method->deliveryZoneId !== null && $method->deliveryZoneId !== $zoneId)) {
                continue;
            }

            $option = new stdClass();
            $option->id = $method->id;
            $option->name = $method->name;
            $result->deliveries[] = $option;

            if ($method->id === $delivery) {
                $result->delivery = $delivery;
                $result->deliveryMethod = $method->name;
                $result->deliveryFee = $method->fee;
                $result->total += $method->fee;
                $result->lines[] = $this->line($method->name, $method->fee);
            }
        }

        if ($result->total > 9007199254740991) {
            throw new ConflictHttpException('Order total exceeds the supported maximum.');
        }

        $result->shippingFee = $result->deliveryFee;
        $result->payments = $this->providers->list($result->currency, $result->total, $this->catalog->settings()->paymentMethods);

        foreach ($result->payments as $option) {
            if ($option->id === $payment) {
                $result->payment = $payment;
            }
        }

        return $result;
    }

    private function line(string $name, int $amount): object
    {
        $line = new stdClass();
        $line->label = $name;
        $line->amount = $amount;
        return $line;
    }

    public function quote(User $user, object $input): object
    {
        $address = Input::text($input->address ?? null, 'address', 2000);
        $code = isset($input->promoCode) ? $this->promotions->normalize($input->promoCode) : null;
        $zoneId = isset($input->deliveryZoneId) ? Input::number($input->deliveryZoneId, 'deliveryZoneId', 1) : null;
        $view = $this->calculate($user, $zoneId, (int) ($input->delivery ?? 0), (string) ($input->payment ?? ''), $code);
        return $this->issueQuote($user, $address, $view);
    }

    private function issueQuote(User $user, string $address, object $view): object
    {
        $view->id = null;

        if ($view->delivery !== '' && $view->payment !== '') {
            $quote = $this->rows->createQuote();
            $quote->owner = $user->getId();
            $quote->address = $address;
            $quote->deliveryZoneId = $view->deliveryZoneId;
            $quote->delivery = $view->delivery;
            $quote->payment = $view->payment;
            $quote->promoCode = $view->promoCode;
            $quote->promoCodeId = $view->promoCodeId;
            unset($view->id);
            $quote->fingerprint = hash('sha256', json_encode($view, JSON_THROW_ON_ERROR));
            $quote->expires = time() + 900;
            $this->rows->save($quote);
            $view->id = $quote->id;
        }

        unset($view->promoCodeId);
        $request = $this->requests->getCurrentRequest();

        foreach ($view->items as $item) {
            $product = $this->rows->get(Product::class, $item->productId);

            if ($request !== null && isset($product->imageIds[0])) {
                $item->imageUrl = $this->catalog->image($product->imageIds[0], $request)->url;
            }
        }

        return $view;
    }

    public function place(User $user, int $quoteId, string $key, mixed $code = null, ?int $expectedTotal = null): object
    {
        $owner = $user->getId();
        $this->transactions->lockCustomer($owner);

        $prior = $this->history->findCheckoutAttempt($owner, $quoteId, $key);

        if ($prior !== null) {
            if ($prior->quoteId !== $quoteId) {
                throw new ConflictHttpException('This attempt belongs to a different quote.');
            }

            return $this->view($prior);
        }

        $quote = $this->rows->get(Quote::class, $quoteId);

        if ($quote->owner !== $owner) {
            throw new NotFoundHttpException();
        }

        if ($code !== null && $this->promotions->normalize($code) !== $quote->promoCode) {
            throw new ConflictHttpException('Promo code changed. Request a new quote.');
        }

        $this->transactions->lockCheckout($owner, $quote->promoCodeId);
        $current = $this->calculate($user, $quote->deliveryZoneId, $quote->delivery, $quote->payment, $quote->promoCode);

        $fingerprint = hash('sha256', json_encode($current, JSON_THROW_ON_ERROR));

        if (($expectedTotal !== null && $current->total !== $expectedTotal) || $fingerprint !== $quote->fingerprint) {
            return new QuoteRevision($this->issueQuote($user, $quote->address, $current));
        }

        if ($quote->expires < time()) {
            throw new ConflictHttpException('Your quote changed or expired. Review the latest total.');
        }

        $order = $this->rows->createPurchase();
        $order->owner = $owner;
        $order->customerName = $user->name;
        $order->customerEmail = $user->getEmail();
        $order->address = $quote->address;

        if ($current->deliveryZoneName !== null) {
            $order->address .= ', ' . $current->deliveryZoneName;
        }

        $order->deliveryZoneId = $quote->deliveryZoneId;
        $order->quoteId = $quoteId;
        $order->requestKey = $key;
        $order->reference = 'EC-' . bin2hex(random_bytes(8));
        $order->placed = time();
        $order->itemsJson = json_encode($current->items, JSON_THROW_ON_ERROR);
        $order->currency = $current->currency;
        $order->total = $current->total;
        $order->promoCodeId = $quote->promoCodeId;
        $order->promoCode = $current->promoCode;
        $order->subtotalBeforeDiscount = $current->subtotalBeforeDiscount;
        $order->discountAmount = $current->discountAmount;

        if ($order->promoCodeId !== null) {
            $this->promotions->redeem($this->rows->get(PromoCode::class, $order->promoCodeId));
        }

        $order->deliveryFee = $current->deliveryFee;
        $order->deliveryMethod = $current->deliveryMethod;
        $order->payment = $quote->payment;
        $order->status = 'placed';
        $this->providers->get($order->payment)->initialize($order);
        $order->version = 1;
        $this->rows->save($order);

        foreach ($current->items as $item) {
            $variant = $this->inventory->resolve($item->id, $item->variantId ?? null);
            $this->inventory->move($variant, -$item->quantity, 'sale', 'order', $order->id);
        }

        foreach ($this->carts->lines('u:' . $user->getId()) as $line) {
            $this->rows->remove($line);
        }

        $this->saveOrder($order);

        return $this->view($order);
    }

    private function saveOrder(Purchase $order): void
    {
        $this->rows->save($order);
        $this->alerts->order($order);

        if (in_array($order->status, ['placed', 'shipped', 'delivered'], true)) {
            $this->transactions->afterCommit(new OrderStatusChanged(
                recipient: $order->customerEmail,
                number: $order->reference,
                status: $order->status,
                trackingUrl: $this->history->getTrackingUrl($order),
                carrier: $order->carrier,
                trackingNumber: $order->trackingNumber,
                carrierUrl: $order->trackingUrl,
                total: $order->total,
                currency: $order->currency,
                payment: $order->payment,
                deliveredAt: $order->status === 'delivered' ? time() : null,
            ));
        }
    }

    public function view(Purchase $order): object
    {
        $view = (object) get_object_vars($order);
        unset($view->promoCodeId, $view->owner, $view->quoteId, $view->requestKey, $view->itemsJson);
        $view->number = $order->reference;
        $view->orderUrl = $this->history->getTrackingUrl($order);
        $view->trackingUrl = $order->trackingUrl ?? $view->orderUrl;
        $view->items = json_decode($order->itemsJson);
        $view->allowedTransitions = match ($order->status) {
            'placed' => ['pack', 'cancel'],
            'packing' => ['ship', 'cancel'],
            'shipped' => ['deliver'],
            default => [],
        };

        if ($order->payment === 'payme') {
            $view->paymentUrl = $this->payme->getPaymentUrl($order);
            $view->paymentTestMode = $this->payme->isTestMode();
            $view->allowedTransitions = match ($order->status) {
                'placed' => $order->paymentStatus === 'paid' ? ['pack'] : ($this->ledger->getActive($order) === null ? ['cancel'] : []),
                'packing' => ['ship'],
                'shipped' => ['deliver'],
                default => [],
            };
        }

        return $view;
    }

    public function confirmPayment(Purchase $order, int $collected): void
    {
        $order->paymentStatus = 'paid';
        $order->collected = $collected;
        $order->version++;
        $this->rows->save($order);
        $this->alerts->order($order, "paid");
        $this->transactions->afterCommit(new OrderStatusChanged($order->customerEmail, $order->reference, 'paid', $this->history->getTrackingUrl($order)));
    }

    public function cancel(Purchase $order, bool $refund = false): void
    {
        foreach (json_decode($order->itemsJson) as $item) {
            $variant = $this->inventory->resolve($item->id, $item->variantId ?? null);
            $this->inventory->move($variant, $item->quantity, 'order_cancellation', 'order', $order->id);
        }

        $order->status = 'cancelled';
        $order->paymentStatus = $refund ? 'refunded' : 'cancelled';
        $order->collected = 0;
        $order->version++;
        $this->rows->save($order);
        $this->alerts->order($order);
    }

    public function transition(Purchase $order, object $input): object
    {
        $action = $input->transition ?? '';

        if ($action === 'tracking' && $order->status === 'shipped' && ($input->version ?? null) === $order->version) {
            Shipment::update($order, $input);
            $order->version++;
            $this->rows->save($order);

            return $this->view($order);
        }

        if (($input->version ?? null) !== $order->version || !in_array($action, $this->view($order)->allowedTransitions, true)) {
            throw new ConflictHttpException('Order state changed.');
        }

        if ($action === 'cancel') {
            $this->cancel($order);

            return $this->view($order);
        }

        $order->status = match ($action) {
            'pack' => 'packing', 'ship' => 'shipped', 'deliver' => 'delivered'
        };

        if ($action === 'ship') {
            Shipment::update($order, $input);
        }

        if ($action === 'deliver') {
            $this->providers->get($order->payment)->handleDelivery($order);
        }

        $order->version++;
        $this->saveOrder($order);

        return $this->view($order);
    }
}

