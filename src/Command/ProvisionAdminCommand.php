<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Shop\Accounts;
use stdClass;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'shop:create-admin', description: 'Create a store administrator')]
final class ProvisionAdminCommand extends Command
{
    public function __construct(private readonly Accounts $accounts)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $data = new stdClass();
        $data->email = $input->getArgument('email');
        $data->password = $io->askHidden('Password (8–72 bytes)');
        $this->accounts->register($data, true);
        $io->success('Administrator created.');
        return Command::SUCCESS;
    }
}

