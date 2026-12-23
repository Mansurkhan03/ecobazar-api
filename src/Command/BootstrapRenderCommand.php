<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\ProductVariant\Inventory;
use App\Component\Shop\Accounts;
use App\Component\Shop\Catalog;
use App\Component\Shop\Records;
use App\Entity\Category;
use App\Entity\Product;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function getenv;
use function in_array;
use function mb_strtolower;
use function trim;

#[AsCommand(name: 'shop:bootstrap-render', description: 'Provision the configured administrator and optionally seed an empty catalog')]
final class BootstrapRenderCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly Accounts $accounts,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Records $rows,
        private readonly Catalog $catalog,
        private readonly Inventory $inventory,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $email = mb_strtolower(trim(getenv('ECOBAZAR_BOOTSTRAP_ADMIN_EMAIL') ?: ''));
        $password = getenv('ECOBAZAR_BOOTSTRAP_ADMIN_PASSWORD');
        $seed = getenv('ECOBAZAR_SEED_EMPTY_CATALOG') === '1';

        if ($email === '' && $password === false && !$seed) {
            return Command::SUCCESS;
        }

        if (($email === '') !== ($password === false || $password === '')) {
            $output->writeln('<error>Set both administrator bootstrap environment variables.</error>');

            return Command::FAILURE;
        }

        return $this->em->wrapInTransaction(function () use ($email, $password, $seed, $output): int {
            $this->em->getConnection()->fetchOne('SELECT id FROM shop_write_lock WHERE id = 1 FOR UPDATE');

            if ($email !== '') {
                $user = $this->users->findOneByEmail($email);

                if ($user === null) {
                    $this->accounts->register((object) ['email' => $email, 'password' => $password], true);
                    $output->writeln('Store administrator created.');
                } elseif ($user->isDeleted() || !in_array('ROLE_ADMIN', $user->getRoles(), true) || !$this->hasher->isPasswordValid($user, $password)) {
                    $output->writeln('<error>The bootstrap credentials do not match an active administrator. Existing accounts were left intact.</error>');

                    return Command::FAILURE;
                }
            }

            if ($seed && $this->em->getRepository(Product::class)->count([]) === 0) {
                $this->seedCatalog();
                $output->writeln('Sample products added to the empty catalog.');
            }

            return Command::SUCCESS;
        });
    }

    private function seedCatalog(): void
    {
        foreach ([
            ['Sample Fruit', 'Sample orchard apples'],
            ['Sample Vegetables', 'Sample garden carrots'],
        ] as [$categoryName, $productName]) {
            $category = $this->em->getRepository(Category::class)->findOneBy(['name' => $categoryName]);

            if ($category === null) {
                $category = $this->rows->createCategory();
                $category->name = $categoryName;
                $category->visible = true;
                $this->rows->save($category);
            }

            $product = $this->rows->createProduct();
            $product->name = $productName;
            $product->description = 'Sample catalog item for storefront setup.';
            $product->categoryId = $category->getId();
            $product->currency = $this->catalog->currency();
            $product->price = 15000;
            $product->stock = 20;
            $product->unit = 'kg';
            $product->published = true;
            $this->rows->save($product);
            $this->inventory->seedDefault($product);
        }
    }
}
