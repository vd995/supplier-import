<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Api\ApiError;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Called by Symfony when a request has ended in an error. For the addresses of the API
 * it answers with a short JSON message, in place of Symfony's HTML error page.
 *
 * The priority is its place among the listeners for errors: after the one that writes
 * the error to the log (0), and before the one that builds the HTML page (-128).
 */
#[AsEventListener(priority: -64)]
final class ApiExceptionListener
{
    public function __construct(
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api/')) {
            return;
        }

        $error = ApiError::from($event->getThrowable(), $this->debug);

        $event->setResponse(new JsonResponse(['error' => $error->message], $error->status, $error->headers));
    }
}
