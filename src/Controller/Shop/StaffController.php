<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Shop\Input;
use App\Component\Shop\Records;
use App\Component\Staff\Directory;
use App\Controller\Base\AbstractController;
use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
final class StaffController extends AbstractController
{
    #[Route('/staff', methods:['GET'])]
    #[IsGranted('shop.staff')]
    public function listStaff(Request $request, Directory $directory): JsonResponse
    {
        return new JsonResponse($directory->listAccounts($request, true));
    }

    #[Route('/customers', methods:['GET'])]
    #[IsGranted('shop.customers')]
    public function listCustomers(Request $request, Directory $directory): JsonResponse
    {
        return new JsonResponse($directory->listAccounts($request, false));
    }

    #[Route('/staff/{id<\d+>}/roles', methods:['PATCH'])]
    #[IsGranted('shop.staff')]
    public function updateRoles(int $id, Request $request, Directory $directory, Records $rows): JsonResponse
    {
        $directory->assign($this->getUser(), $rows->get(User::class, $id), Input::read($request, 'roles')->roles ?? null);
        return new JsonResponse(null, 204);
    }

    #[Route('/audit-logs', methods:['GET'])]
    #[IsGranted('shop.audit')]
    public function listLogs(Request $request, Directory $directory): JsonResponse
    {
        return new JsonResponse($directory->listLogs($request));
    }
}
