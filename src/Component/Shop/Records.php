<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Address\AddressFactory;
use App\Component\Address\AddressManager;
use App\Component\CartLine\CartLineFactory;
use App\Component\CartLine\CartLineManager;
use App\Component\Category\CategoryFactory;
use App\Component\Category\CategoryManager;
use App\Component\Delivery\DeliveryFactory;
use App\Component\Delivery\DeliveryManager;
use App\Component\DeliveryZone\DeliveryZoneFactory;
use App\Component\DeliveryZone\DeliveryZoneManager;
use App\Component\Media\MediaFactory;
use App\Component\Media\MediaManager;
use App\Component\Page\PageFactory;
use App\Component\Page\PageManager;
use App\Component\Product\ProductFactory;
use App\Component\Product\ProductManager;
use App\Component\Purchase\PurchaseFactory;
use App\Component\Purchase\PurchaseManager;
use App\Component\Quote\QuoteFactory;
use App\Component\Quote\QuoteManager;
use App\Component\Recovery\RecoveryFactory;
use App\Component\Recovery\RecoveryManager;
use App\Component\Review\ReviewFactory;
use App\Component\Review\ReviewManager;
use App\Component\StoreSettings\StoreSettingsFactory;
use App\Component\StoreSettings\StoreSettingsManager;
use App\Component\Wish\WishFactory;
use App\Component\Wish\WishManager;
use App\Entity\Address;
use App\Entity\CartLine;
use App\Entity\Category;
use App\Entity\Delivery;
use App\Entity\DeliveryZone;
use App\Entity\Media;
use App\Entity\Page;
use App\Entity\Product;
use App\Entity\Purchase;
use App\Entity\Quote;
use App\Entity\Recovery;
use App\Entity\Review;
use App\Entity\StoreSettings;
use App\Entity\Wish;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class Records
{
    public function __construct(
        private EntityManagerInterface $em,
        private CategoryFactory $categoryFactory,
        private CategoryManager $categoryManager,
        private ProductFactory $productFactory,
        private ProductManager $productManager,
        private MediaFactory $mediaFactory,
        private MediaManager $mediaManager,
        private AddressFactory $addressFactory,
        private AddressManager $addressManager,
        private WishFactory $wishFactory,
        private WishManager $wishManager,
        private ReviewFactory $reviewFactory,
        private ReviewManager $reviewManager,
        private CartLineFactory $cartlineFactory,
        private CartLineManager $cartlineManager,
        private DeliveryFactory $deliveryFactory,
        private DeliveryZoneFactory $deliveryZoneFactory,
        private DeliveryManager $deliveryManager,
        private DeliveryZoneManager $deliveryZoneManager,
        private PageFactory $pageFactory,
        private PageManager $pageManager,
        private StoreSettingsFactory $storesettingsFactory,
        private StoreSettingsManager $storesettingsManager,
        private QuoteFactory $quoteFactory,
        private QuoteManager $quoteManager,
        private PurchaseFactory $purchaseFactory,
        private PurchaseManager $purchaseManager,
        private RecoveryFactory $recoveryFactory,
        private RecoveryManager $recoveryManager,
    ) {
    }

    public function createCategory(): Category
    {
        return $this->categoryFactory->create();
    }

    public function createProduct(): Product
    {
        return $this->productFactory->create();
    }

    public function createMedia(): Media
    {
        return $this->mediaFactory->create();
    }

    public function createAddress(): Address
    {
        return $this->addressFactory->create();
    }

    public function createWish(): Wish
    {
        return $this->wishFactory->create();
    }

    public function createReview(): Review
    {
        return $this->reviewFactory->create();
    }

    public function createCartLine(): CartLine
    {
        return $this->cartlineFactory->create();
    }

    public function createDelivery(): Delivery
    {
        return $this->deliveryFactory->create();
    }

    public function createDeliveryZone(): DeliveryZone
    {
        return $this->deliveryZoneFactory->create();
    }

    public function createPage(): Page
    {
        return $this->pageFactory->create();
    }

    public function createStoreSettings(): StoreSettings
    {
        return $this->storesettingsFactory->create();
    }

    public function createQuote(): Quote
    {
        return $this->quoteFactory->create();
    }

    public function createPurchase(): Purchase
    {
        return $this->purchaseFactory->create();
    }

    public function createRecovery(): Recovery
    {
        return $this->recoveryFactory->create();
    }

    public function save(object $row): void
    {
        match ($row::class) {
            Category::class => $this->categoryManager->save($row, true),
            Product::class => $this->productManager->save($row, true),
            Media::class => $this->mediaManager->save($row, true),
            Address::class => $this->addressManager->save($row, true),
            Wish::class => $this->wishManager->save($row, true),
            Review::class => $this->reviewManager->save($row, true),
            CartLine::class => $this->cartlineManager->save($row, true),
            Delivery::class => $this->deliveryManager->save($row, true),
            DeliveryZone::class => $this->deliveryZoneManager->save($row, true),
            Page::class => $this->pageManager->save($row, true),
            StoreSettings::class => $this->storesettingsManager->save($row, true),
            Quote::class => $this->quoteManager->save($row, true),
            Purchase::class => $this->purchaseManager->save($row, true),
            Recovery::class => $this->recoveryManager->save($row, true),
        };
    }

    public function get(string $class, int $id): object
    {
        return $this->em->find($class, $id) ?? throw new NotFoundHttpException('Record unavailable.');
    }

    public function find(string $class, int $id): ?object
    {
        return $this->em->find($class, $id);
    }

    public function list(string $class, ?string $field = null, mixed $value = null): array
    {
        $query = $this->em->createQueryBuilder()->select('r')->from($class, 'r')->orderBy('r.id', 'ASC');

        if ($field !== null) {
            $query->where('r.' . $field . ' = :value')->setParameter('value', $value);
        }

        return $query->getQuery()->getResult();
    }

    public function matching(string $class, array $criteria): array
    {
        return $this->em->getRepository($class)->findBy($criteria, ['id' => 'ASC']);
    }

    public function remove(object $row): void
    {
        $this->em->remove($row);
        $this->em->flush();
    }
}
