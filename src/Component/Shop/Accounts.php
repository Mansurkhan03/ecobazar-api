<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\Account\RecoveryMailer;
use App\Component\Core\ParameterGetter;
use App\Component\Staff\Permissions;
use App\Component\User\UserFactory;
use App\Component\User\UserManager;
use App\Entity\Address;
use App\Entity\Purchase;
use App\Entity\Recovery;
use App\Entity\User;
use App\Repository\UserRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

use function array_map;
use function bin2hex;
use function filter_var;
use function hash;
use function is_string;
use function mb_strtolower;
use function random_bytes;
use function rtrim;
use function strlen;
use function time;

final readonly class Accounts
{
    public function __construct(private UserRepository $users, private UserFactory $factory, private UserManager $manager, private UserPasswordHasherInterface $hasher, private JWTTokenManagerInterface $jwt, private ParameterGetter $params, private Carts $carts, private Orders $orders, private Records $rows, private RecoveryMailer $mailer)
    {
    }

    public function register(object $input, bool $admin = false): User
    {
        $email = $this->email($input);
        $password = $this->password($input);

        if ($this->users->findOneByEmail($email) !== null) {
            Input::reject('email');
        }

        $user = $this->factory->create($email, $password);
        $user->name = $input->name ?? '';

        if ($admin) {
            $user->addRole('ROLE_ADMIN');
        }

        $this->manager->save($user, true);
        return $user;
    }

    public function login(object $input, Request $request): object
    {
        $user = $this->users->findOneByEmail($this->email($input));

        if ($user === null || $user->isDeleted() || !$this->hasher->isPasswordValid($user, $this->password($input))) {
            throw new HttpException(401, 'Invalid email or password.');
        }

        $this->carts->merge($request, $user);
        $result = new stdClass();
        $result->token = $this->jwt->create($user);
        return $result;
    }

    public function revoke(User $user): void
    {
        $user->authVersion++;
        $this->manager->save($user, true);
    }

    public function profile(User $user): object
    {
        $result = new stdClass();
        $result->name = $user->name;
        $result->email = $user->getEmail();
        $result->id = $user->getId();
        $result->capabilities = Permissions::getFlags($user);
        $result->roles = $user->getRoles();
        $result->addresses = array_map(function ($address) {
            $view = new stdClass();
            $view->id = $address->id;
            $view->address = $address->address;
            $view->deliveryZoneId = $address->deliveryZoneId;
            return $view;
        }, $this->rows->list(Address::class, 'owner', $user->getId()));
        $result->orders = array_map($this->orders->view(...), $this->rows->list(Purchase::class, 'owner', $user->getId()));
        return $result;
    }

    public function recover(object $input): void
    {
        $user = $this->users->findOneByEmail($this->email($input));

        if ($user === null || $user->isDeleted()) {
            return;
        }

        foreach ($this->rows->list(Recovery::class, 'owner', $user->getId()) as $old) {
            $this->rows->remove($old);
        }

        $token = bin2hex(random_bytes(32));
        $record = $this->rows->createRecovery();
        $record->owner = $user->getId();
        $record->expires = time() + 900;
        $record->digest = hash('sha256', $token);
        $this->rows->save($record);
        $link = rtrim($this->params->getString('shop.frontend'), '/') . '/reset#token=' . $token;
        $this->mailer->send($user->getEmail(), $link);
    }

    public function reset(object $input): void
    {
        $token = Input::text($input->token ?? null, 'token');
        $rows = $this->rows->list(Recovery::class, 'digest', hash('sha256', $token));
        $record = $rows[0] ?? null;

        if ($record === null || $record->expires < time()) {
            Input::reject('token');
        }

        $user = $this->users->find($record->owner);
        $user->setPassword($this->hasher->hashPassword($user, $this->password($input)));
        $this->revoke($user);
        $this->rows->remove($record);
    }

    private function email(object $input): string
    {
        $email = mb_strtolower(Input::text($input->email ?? null, 'email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            Input::reject('email');
        }

        return $email;
    }

    private function password(object $input): string
    {
        $password = $input->password ?? null;

        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            Input::reject('password');
        }

        return $password;
    }
}

