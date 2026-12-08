<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The security test: without the right X-API-KEY header the API answers 401.
 *
 * WebTestCase calls the application directly, without a web server. None of these calls
 * needs the database: a request without the right key is turned away before any
 * controller runs.
 */
final class ApiKeySecurityTest extends WebTestCase
{
    // The key of the test environment, set in .env.test.
    private const API_KEY = 'test-api-key';

    // An ID of the right form, so that the address exists. No import has to have it.
    private const SUMMARY = '/api/imports/01a25173-8174-7d90-8bf1-bc3c4720e633';

    public function testWithoutAKeyTheApiAnswers401(): void
    {
        $client = static::createClient();

        $client->request('GET', self::SUMMARY);

        $this->assertResponseStatusCodeSame(401);
        $this->assertJsonStringEqualsJsonString(
            '{"error": "Invalid or missing API key."}',
            (string) $client->getResponse()->getContent(),
        );
    }

    public function testWithAWrongKeyTheApiAnswers401(): void
    {
        $client = static::createClient();

        // A header named X-API-KEY is passed to the test client as HTTP_X_API_KEY.
        $client->request('GET', self::SUMMARY, server: ['HTTP_X_API_KEY' => 'not-the-key']);

        $this->assertResponseStatusCodeSame(401);
    }

    public function testEveryAddressOfTheApiNeedsTheKey(): void
    {
        $client = static::createClient();

        $addresses = [
            ['POST', '/api/imports'],
            ['GET', self::SUMMARY],
            ['GET', self::SUMMARY.'/products'],
            ['GET', self::SUMMARY.'/dropped'],
        ];

        foreach ($addresses as [$method, $address]) {
            $client->request($method, $address);

            $this->assertResponseStatusCodeSame(401, $method.' '.$address);
        }
    }

    // An upload without a file is refused by the controller itself, with 400. That the
    // request got that far shows that the key was accepted.
    public function testWithTheRightKeyTheRequestReachesTheController(): void
    {
        $client = static::createClient();

        $client->request('POST', '/api/imports', server: ['HTTP_X_API_KEY' => self::API_KEY]);

        $this->assertResponseStatusCodeSame(400);
    }

    public function testTheHealthCheckNeedsNoKey(): void
    {
        $client = static::createClient();

        $client->request('GET', '/health');

        $this->assertResponseIsSuccessful();
    }

    public function testTheBareAddressNeedsNoKeyAndLeadsToTheDashboard(): void
    {
        $client = static::createClient();

        $client->request('GET', '/');

        $this->assertResponseRedirects('/dashboard');
    }
}
