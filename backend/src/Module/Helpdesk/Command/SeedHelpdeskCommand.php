<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\Command;

use App\Module\AccessControl\Entity\Role;
use App\Module\Auth\Entity\User;
use App\Module\Helpdesk\Entity\Ticket;
use App\Module\Helpdesk\Entity\TicketComment;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[AsCommand(
    name: 'app:seed-helpdesk',
    description: 'Seed realistic sample B2B helpdesk users, tickets, and comments (idempotent).',
)]
final class SeedHelpdeskCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $existingCount = (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(t.id)')
            ->from(Ticket::class, 't')
            ->getQuery()
            ->getSingleScalarResult();

        if ($existingCount >= 6) {
            $io->note(sprintf('Helpdesk already has %d tickets. Skipping seed.', $existingCount));

            return Command::SUCCESS;
        }

        $userRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_USER']);
        $agentRole = $this->entityManager->getRepository(Role::class)->findOneBy(['name' => 'ROLE_AGENT']);

        $andi = $this->findOrCreateUser('andi.wijaya@acme-corp.id', 'Andi Wijaya', 'DemoUser#2026!', $userRole);
        $siti = $this->findOrCreateUser('siti.rahma@nusantara.co.id', 'Siti Rahma', 'DemoUser#2026!', $userRole);
        $agent = $this->findOrCreateUser('agent.budi@garudabase.dev', 'Budi Santoso', 'DemoAgent#2026!', $agentRole);

        $samples = [
            [
                'requester' => $andi,
                'assignee' => $agent,
                'subject' => 'Production SSO SAML Callback Returning HTTP 500',
                'description' => "After rotating our Okta IdP certificate this morning, enterprise users in tenant acme-corp cannot complete SSO login.\n\nSteps to reproduce:\n1. Navigate to /login\n2. Click Sign in with SSO\n3. Redirected back with HTTP 500.",
                'priority' => Ticket::PRIORITY_CRITICAL,
                'category' => 'access',
                'status' => Ticket::STATUS_IN_PROGRESS,
                'comments' => [
                    ['author' => $andi, 'internal' => false, 'body' => 'Attached the SAML response trace from HAR capture. Roughly 140 employees are impacted.'],
                    ['author' => $agent, 'internal' => true, 'body' => 'Internal: Confirmed SHA-256 fingerprint mismatch in tenant_idp_certs. Preparing hotfix rotation.'],
                    ['author' => $agent, 'internal' => false, 'body' => 'We have identified the certificate fingerprint mismatch and are deploying the updated metadata now.'],
                ],
            ],
            [
                'requester' => $siti,
                'assignee' => $agent,
                'subject' => 'Payment Webhook Signature Verification Failing on EU Cluster',
                'description' => 'Incoming settlement webhooks from Stripe EU are returning 401 Invalid Signature since 04:15 UTC.',
                'priority' => Ticket::PRIORITY_CRITICAL,
                'category' => 'bug',
                'status' => Ticket::STATUS_OPEN,
                'comments' => [
                    ['author' => $siti, 'internal' => false, 'body' => 'Please prioritize this — automated invoice reconciliation is paused.'],
                ],
            ],
            [
                'requester' => $andi,
                'assignee' => $agent,
                'subject' => 'Unable to Export Monthly Audit Log CSV (>50k rows)',
                'description' => 'When filtering Audit Logs for November 2026, clicking Export CSV times out after 30 seconds.',
                'priority' => Ticket::PRIORITY_HIGH,
                'category' => 'bug',
                'status' => Ticket::STATUS_OPEN,
                'comments' => [
                    ['author' => $agent, 'internal' => true, 'body' => 'Internal: Need streamed Symfony StreamedResponse + chunked Doctrine iteration for >50k rows.'],
                ],
            ],
            [
                'requester' => $siti,
                'assignee' => $agent,
                'subject' => 'MFA TOTP Recovery Request for Finance Director',
                'description' => 'Finance Director replaced their iPhone and needs TOTP MFA reset after identity verification.',
                'priority' => Ticket::PRIORITY_HIGH,
                'category' => 'access',
                'status' => Ticket::STATUS_IN_PROGRESS,
                'comments' => [
                    ['author' => $siti, 'internal' => false, 'body' => 'Signed approval memo from VP Security attached in internal portal.'],
                    ['author' => $agent, 'internal' => false, 'body' => 'Identity verified. Triggering admin MFA reset and revoking stale sessions shortly.'],
                ],
            ],
            [
                'requester' => $andi,
                'assignee' => null,
                'subject' => 'Add Custom SLA Escalation Rule for Enterprise Tier',
                'description' => 'Requesting ability to auto-notify #noc-alerts Slack channel when a Critical ticket is within 30 minutes of SLA breach.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'category' => 'feature',
                'status' => Ticket::STATUS_OPEN,
                'comments' => [],
            ],
            [
                'requester' => $siti,
                'assignee' => $agent,
                'subject' => 'Invoice #INV-2026-1142 VAT Tax ID Correction',
                'description' => 'Please update our NPWP / VAT registration number on November invoice #INV-2026-1142 for accounting.',
                'priority' => Ticket::PRIORITY_MEDIUM,
                'category' => 'billing',
                'status' => Ticket::STATUS_RESOLVED,
                'comments' => [
                    ['author' => $agent, 'internal' => false, 'body' => 'Updated billing profile and re-issued PDF invoice #INV-2026-1142-R1.'],
                ],
            ],
            [
                'requester' => $andi,
                'assignee' => $agent,
                'subject' => 'Dark Mode Contrast Adjustment on Mobile Safari',
                'description' => 'Secondary muted labels inside the filter bar are slightly dim in bright sunlight.',
                'priority' => Ticket::PRIORITY_LOW,
                'category' => 'general',
                'status' => Ticket::STATUS_RESOLVED,
                'comments' => [
                    ['author' => $agent, 'internal' => false, 'body' => 'Shipped updated WCAG AA contrast tokens in Garuda UI v1.0.'],
                ],
            ],
            [
                'requester' => $siti,
                'assignee' => $agent,
                'subject' => 'Update Onboarding Documentation Link for New Agents',
                'description' => 'The internal runbook link on the Helpdesk welcome email still points to the old Confluence space.',
                'priority' => Ticket::PRIORITY_LOW,
                'category' => 'general',
                'status' => Ticket::STATUS_CLOSED,
                'comments' => [],
            ],
        ];

        foreach ($samples as $item) {
            $ticket = new Ticket(
                $item['requester'],
                $item['subject'],
                $item['description'],
                $item['priority'],
                $item['category'],
            );
            $ticket->setStatus($item['status']);
            if ($item['assignee'] instanceof User) {
                $ticket->setAssignee($item['assignee']);
            }
            $this->entityManager->persist($ticket);

            foreach ($item['comments'] as $c) {
                $comment = new TicketComment($ticket, $c['author'], $c['body'], $c['internal']);
                $this->entityManager->persist($comment);
            }
        }

        $this->entityManager->flush();
        $io->success(sprintf('Seeded %d sample B2B helpdesk tickets with conversations and internal agent notes.', \count($samples)));

        return Command::SUCCESS;
    }

    private function findOrCreateUser(string $email, string $fullName, string $password, ?Role $role): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user instanceof User) {
            return $user;
        }

        $user = new User($email);
        $user->setFullName($fullName);
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->markEmailVerified();
        if ($role instanceof Role) {
            $user->addRole($role);
        }
        $this->entityManager->persist($user);

        return $user;
    }
}
