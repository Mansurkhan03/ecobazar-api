<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Payment\PaymeError;
use App\Component\Payment\PaymeMerchant;
use App\Component\Payment\PaymePaymentProvider;
use App\Controller\Base\AbstractController;
use stdClass;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

use function is_int;
use function is_object;
use function is_string;
use function json_decode;
use function json_last_error;

use const JSON_ERROR_NONE;

final class PaymeController extends AbstractController
{
    #[Route('/payments/payme/webhook', methods: ['POST'])]
    public function receive(Request $request, PaymeMerchant $merchant, PaymePaymentProvider $provider): JsonResponse
    {
        $payload = json_decode($request->getContent(), depth: 32);
        $reply = new stdClass();
        $reply->jsonrpc = '2.0';
        $id = $payload->id ?? null;
        $reply->id = is_int($id) || is_string($id) ? $id : null;

        try {
            if (!$provider->isAuthorized((string) $request->headers->get('Authorization'))) {
                throw new PaymeError(-32504);
            }

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new PaymeError(-32700);
            }

            if ($reply->id === null || ($payload->jsonrpc ?? '2.0') !== '2.0' || !is_string($payload->method ?? null) || !is_object($payload->params ?? null)) {
                throw new PaymeError(-32600);
            }

            $reply->result = $merchant->execute($payload->method, $payload->params);
        } catch (PaymeError $error) {
            $reply->error = $error->describe();
        }

        return new JsonResponse($reply);
    }
}

