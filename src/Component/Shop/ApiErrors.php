<?php

declare(strict_types=1);

namespace App\Component\Shop;

use App\Component\PromoCode\PromoError;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use stdClass;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;

use function str_starts_with;

final class ApiErrors
{
    #[AsEventListener(priority: 1)]
    public function handleException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $error = $event->getThrowable();

        if ($error instanceof AccessDeniedException || $error instanceof AuthenticationException) {
            return;
        }

        $body = new stdClass();
        $status = $error instanceof HttpExceptionInterface ? $error->getStatusCode() : 500;
        $body->detail = $status === 500 ? 'Internal server error.' : $error->getMessage();

        if ($error instanceof UniqueConstraintViolationException) {
            $status = 409;
            $body->detail = 'This record already exists.';
        }

        if ($error instanceof PromoError) {
            $body->code = $error->reason;
        }

        if ($error instanceof InvalidField) {
            $field = new stdClass();
            $field->propertyPath = $error->field;
            $field->message = $error->getMessage();
            $body->violations = [$field];
        }

        $event->setResponse(new JsonResponse($body, $status));
    }
}

