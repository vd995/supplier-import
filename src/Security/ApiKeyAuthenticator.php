<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Lets a request through when it carries the right key in the X-API-KEY header.
 * Which addresses need a key is written in config/packages/security.yaml.
 */
final class ApiKeyAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const HEADER = 'X-API-KEY';

    public function __construct(
        private readonly ApiKeyChecker $checker,
    ) {
    }

    // Only a request that brings the header is judged here. One without it goes on with
    // no caller, and start() below turns it away if its address needs one.
    public function supports(Request $request): ?bool
    {
        return $request->headers->has(self::HEADER);
    }

    public function authenticate(Request $request): Passport
    {
        if (!$this->checker->isValid($request->headers->get(self::HEADER))) {
            throw new BadCredentialsException('The API key is not the right one.');
        }

        // There are no accounts. Whoever sends the right key is the same caller, the
        // "API client", and that caller holds the one role the addresses ask for.
        return new SelfValidatingPassport(
            new UserBadge('api-client', static fn (): InMemoryUser => new InMemoryUser('api-client', null, ['ROLE_API'])),
        );
    }

    // The key was right. Nothing to answer here: the request goes on to its controller.
    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    // The key was wrong.
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return $this->unauthorized();
    }

    // No key was sent, and the address needs one.
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->unauthorized();
    }

    // One answer for a missing key and for a wrong one, so that a stranger does not
    // learn which of the two it was.
    private function unauthorized(): JsonResponse
    {
        return new JsonResponse(['error' => 'Invalid or missing API key.'], Response::HTTP_UNAUTHORIZED);
    }
}
