<?php

declare(strict_types=1);

namespace App\Command;

use App\Component\Notification\Alerts;
use App\Component\Notification\Telegram;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'shop:send-alerts', description: 'Deliver pending Telegram alerts')]
final class SendAlertsCommand extends Command
{
    public function __construct(private readonly Alerts $alerts, private readonly Telegram $telegram)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->telegram->ready()) {
            $output->writeln('Telegram is not configured.');
            return self::FAILURE;
        }
        $failed = $this->alerts->deliver($this->telegram->send(...));
        $output->writeln("Delivery failures: $failed");
        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
