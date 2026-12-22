<?php

declare(strict_types=1);

namespace App\Command;

use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

use function time;

#[AsCommand(name: 'shop:check-jwt', description: 'Verify that the configured JWT signing and verification keys work')]
final class CheckJwtCommand extends Command
{
    public function __construct(private readonly JWTEncoderInterface $encoder)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $token = $this->encoder->encode(['sub' => 'startup-check', 'exp' => time() + 30]);
            $this->encoder->decode($token);
        } catch (Throwable) {
            $output->writeln('<error>JWT check failed. Verify the private key, public key and passphrase, and ensure the runtime user can read both keys.</error>');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
