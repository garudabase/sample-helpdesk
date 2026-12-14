<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;

final class HelpdeskFlowTest extends WebTestCase
{
    public function testTicketLifecycleRbacIsolationAndInternalNotes(): void
    {
        $client = self::createClient();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);

        $application = new Application($kernel);
        (new CommandTester($application->find('app:seed-rbac')))->execute([]);

        $suffix = bin2hex(random_bytes(4));
        $reqAEmail = "reqa_{$suffix}@example.com";
        $reqBEmail = "reqb_{$suffix}@example.com";
        $agentEmail = "agent_{$suffix}@example.com";
        $pass = 'GarudaHelpdesk#2026!';

        // Create Admin (also has tickets:read_all, tickets:assign, tickets:resolve, tickets:internal_note)
        (new CommandTester($application->find('app:create-admin')))->execute([
            'email' => $agentEmail,
            '--password' => $pass,
        ]);

        // Register Requester A & Requester B
        foreach ([$reqAEmail, $reqBEmail] as $email) {
            $client->request('POST', '/api/v1/auth/register', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => '10.1.0.10',
            ], json_encode([
                'email' => $email,
                'password' => $pass,
                'full_name' => 'Requester',
            ], \JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $client->getResponse()->getContent());
        }

        $login = static function (string $email, string $ip) use ($client, $pass): string {
            $client->request('POST', '/api/v1/auth/login', [], [], [
                'CONTENT_TYPE' => 'application/json',
                'REMOTE_ADDR' => $ip,
            ], json_encode(['email' => $email, 'password' => $pass], \JSON_THROW_ON_ERROR));
            self::assertResponseIsSuccessful();
            /** @var array{access_token: string} $data */
            $data = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

            return $data['access_token'];
        };

        $tokenA = $login($reqAEmail, '10.1.0.11');
        $tokenB = $login($reqBEmail, '10.1.0.12');
        $agentToken = $login($agentEmail, '10.1.0.13');

        // 1. Requester A creates a critical ticket with Idempotency-Key
        $idemKey = 'ticket_create_'.$suffix;
        $ticketPayload = json_encode([
            'subject' => 'Production SSO Login Failure',
            'description' => 'Users are receiving HTTP 500 during SAML callback.',
            'priority' => 'critical',
            'category' => 'access',
        ], \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api/v1/tickets', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'HTTP_IDEMPOTENCY_KEY' => $idemKey,
            'REMOTE_ADDR' => '10.1.0.11',
        ], $ticketPayload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $client->getResponse()->getContent());
        /** @var array{id: string, ticket_number: string, priority: string, sla_due_at: string} $ticket */
        $ticket = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertStringStartsWith('HD-', $ticket['ticket_number']);
        self::assertSame('critical', $ticket['priority']);

        // Idempotent replay
        $client->request('POST', '/api/v1/tickets', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'HTTP_IDEMPOTENCY_KEY' => $idemKey,
            'REMOTE_ADDR' => '10.1.0.11',
        ], $ticketPayload);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $client->getResponse()->getContent());
        self::assertSame('true', $client->getResponse()->headers->get('Idempotency-Replayed'));

        // 2. Requester B cannot view Requester A's ticket (403)
        $client->request('GET', '/api/v1/tickets/'.$ticket['id'], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenB,
            'REMOTE_ADDR' => '10.1.0.12',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Requester B list does not include Requester A's ticket
        $client->request('GET', '/api/v1/tickets', [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenB,
            'REMOTE_ADDR' => '10.1.0.12',
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{items: list<array{id: string}>} $listB */
        $listB = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        $idsB = array_column($listB['items'], 'id');
        self::assertNotContains($ticket['id'], $idsB);

        // 3. Requester A cannot post internal note (403), but can post public comment (201)
        $client->request('POST', '/api/v1/tickets/'.$ticket['id'].'/comments', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'REMOTE_ADDR' => '10.1.0.11',
        ], json_encode(['body' => 'Trying internal note', 'is_internal' => true], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('POST', '/api/v1/tickets/'.$ticket['id'].'/comments', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'REMOTE_ADDR' => '10.1.0.11',
        ], json_encode(['body' => 'Attached HAR trace.', 'is_internal' => false], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $client->getResponse()->getContent());

        // 4. Agent posts internal note (201)
        $client->request('POST', '/api/v1/tickets/'.$ticket['id'].'/comments', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$agentToken,
            'REMOTE_ADDR' => '10.1.0.13',
        ], json_encode(['body' => 'Internal: IdP cert expired on tenant-2.', 'is_internal' => true], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $client->getResponse()->getContent());

        // 5. Requester A only sees 1 public comment; Agent sees 2 comments
        $client->request('GET', '/api/v1/tickets/'.$ticket['id'], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'REMOTE_ADDR' => '10.1.0.11',
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{comments: list<array{is_internal: bool}>} $detailA */
        $detailA = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(1, $detailA['comments']);
        self::assertFalse($detailA['comments'][0]['is_internal']);

        $client->request('GET', '/api/v1/tickets/'.$ticket['id'], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$agentToken,
            'REMOTE_ADDR' => '10.1.0.13',
        ]);
        self::assertResponseIsSuccessful();
        /** @var array{comments: list<array{is_internal: bool}>} $detailAgent */
        $detailAgent = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertCount(2, $detailAgent['comments']);

        // 6. Requester A cannot resolve ticket (403); Agent resolves it (200)
        $client->request('PATCH', '/api/v1/tickets/'.$ticket['id'], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$tokenA,
            'REMOTE_ADDR' => '10.1.0.11',
        ], json_encode(['status' => 'resolved'], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $client->request('PATCH', '/api/v1/tickets/'.$ticket['id'], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => 'Bearer '.$agentToken,
            'REMOTE_ADDR' => '10.1.0.13',
        ], json_encode(['status' => 'resolved'], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        /** @var array{status: string, resolved_at: ?string} $resolved */
        $resolved = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertSame('resolved', $resolved['status']);
        self::assertNotNull($resolved['resolved_at']);
    }
}
