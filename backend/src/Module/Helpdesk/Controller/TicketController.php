<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\Controller;

use App\Module\AuditLog\Service\AuditLogger;
use App\Module\Auth\Entity\User;
use App\Module\Helpdesk\DTO\CreateTicketCommentRequest;
use App\Module\Helpdesk\DTO\CreateTicketRequest;
use App\Module\Helpdesk\DTO\UpdateTicketRequest;
use App\Module\Helpdesk\Entity\Ticket;
use App\Module\Helpdesk\Entity\TicketComment;
use App\Module\Helpdesk\Security\TicketVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[Route('/api/v1/tickets')]
final class TicketController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('', name: 'api_v1_tickets_list', methods: ['GET'])]
    public function list(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $status = trim((string) $request->query->get('status', ''));
        $priority = trim((string) $request->query->get('priority', ''));
        $q = trim((string) $request->query->get('q', ''));

        $canReadAll = \in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)
            || \in_array('tickets:read_all', $user->getPermissionCodes(), true);

        $qb = $this->entityManager->createQueryBuilder()
            ->select('t')
            ->from(Ticket::class, 't')
            ->orderBy('t.createdAt', 'DESC');

        if (!$canReadAll) {
            $qb->andWhere('t.requester = :requester')
                ->setParameter('requester', $user->getId());
        }

        if ('' !== $status) {
            $qb->andWhere('t.status = :status')->setParameter('status', $status);
        }

        if ('' !== $priority) {
            $qb->andWhere('t.priority = :priority')->setParameter('priority', $priority);
        }

        if ('' !== $q) {
            $qb->andWhere('(LOWER(t.subject) LIKE :q OR LOWER(t.ticketNumber) LIKE :q)')
                ->setParameter('q', '%'.strtolower($q).'%');
        }

        $countQb = clone $qb;
        $total = (int) $countQb->select('COUNT(t.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();

        /** @var list<Ticket> $tickets */
        $tickets = $qb->setFirstResult(($page - 1) * $limit)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();

        return $this->json([
            'items' => array_map($this->serializeTicketSummary(...), $tickets),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ],
        ]);
    }

    #[Route('', name: 'api_v1_tickets_create', methods: ['POST'])]
    public function create(
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateTicketRequest $dto,
    ): JsonResponse {
        $ticket = new Ticket(
            $user,
            trim($dto->subject),
            trim($dto->description),
            $dto->priority,
            $dto->category,
        );

        $this->entityManager->persist($ticket);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('ticket.created', 'ticket', $ticket->getId()->toRfc4122(), 'success', [
            'ticket_number' => $ticket->getTicketNumber(),
            'priority' => $ticket->getPriority(),
            'category' => $ticket->getCategory(),
        ]);

        return $this->json($this->serializeTicketDetail($ticket, false), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_v1_tickets_detail', methods: ['GET'])]
    public function detail(string $id): JsonResponse
    {
        $ticket = $this->findTicketOrFail($id);
        $this->denyAccessUnlessGranted(TicketVoter::VIEW, $ticket);

        $canSeeInternal = $this->isGranted(TicketVoter::INTERNAL_NOTE, $ticket);

        return $this->json($this->serializeTicketDetail($ticket, $canSeeInternal));
    }

    #[Route('/{id}/comments', name: 'api_v1_tickets_add_comment', methods: ['POST'])]
    public function addComment(
        string $id,
        #[CurrentUser] User $user,
        #[MapRequestPayload] CreateTicketCommentRequest $dto,
    ): JsonResponse {
        $ticket = $this->findTicketOrFail($id);
        $this->denyAccessUnlessGranted(TicketVoter::COMMENT, $ticket);

        if ($dto->is_internal && !$this->isGranted(TicketVoter::INTERNAL_NOTE, $ticket)) {
            throw new AccessDeniedHttpException('Only support agents can post internal notes.');
        }

        $comment = new TicketComment($ticket, $user, trim($dto->body), $dto->is_internal);
        $this->entityManager->persist($comment);
        $this->entityManager->flush();

        $this->auditLogger->logAudit('ticket.comment_added', 'ticket', $ticket->getId()->toRfc4122(), 'success', [
            'comment_id' => $comment->getId()->toRfc4122(),
            'is_internal' => $comment->isInternal(),
        ]);

        return $this->json($this->serializeComment($comment), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'api_v1_tickets_update', methods: ['PATCH'])]
    public function update(
        string $id,
        #[MapRequestPayload] UpdateTicketRequest $dto,
    ): JsonResponse {
        $ticket = $this->findTicketOrFail($id);

        if (null !== $dto->assignee_id) {
            $this->denyAccessUnlessGranted(TicketVoter::ASSIGN, $ticket);
            $assigneeUuid = Uuid::fromString($dto->assignee_id);
            /** @var User|null $assignee */
            $assignee = $this->entityManager->getRepository(User::class)->find($assigneeUuid);
            if (!$assignee instanceof User) {
                throw new NotFoundHttpException('Assignee user not found.');
            }
            $ticket->setAssignee($assignee);
        }

        if (null !== $dto->status) {
            $this->denyAccessUnlessGranted(TicketVoter::RESOLVE, $ticket);
            $ticket->setStatus($dto->status);
        }

        $this->entityManager->flush();

        $this->auditLogger->logAudit('ticket.updated', 'ticket', $ticket->getId()->toRfc4122(), 'success', [
            'status' => $ticket->getStatus(),
            'assignee_id' => $ticket->getAssignee()?->getId()->toRfc4122(),
        ]);

        return $this->json($this->serializeTicketDetail($ticket, $this->isGranted(TicketVoter::INTERNAL_NOTE, $ticket)));
    }

    private function findTicketOrFail(string $id): Ticket
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            throw new NotFoundHttpException('Ticket not found.');
        }

        /** @var Ticket|null $ticket */
        $ticket = $this->entityManager->getRepository(Ticket::class)->find($uuid);
        if (!$ticket instanceof Ticket) {
            throw new NotFoundHttpException('Ticket not found.');
        }

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicketSummary(Ticket $ticket): array
    {
        $requester = $ticket->getRequester();
        $assignee = $ticket->getAssignee();

        return [
            'id' => $ticket->getId()->toRfc4122(),
            'ticket_number' => $ticket->getTicketNumber(),
            'subject' => $ticket->getSubject(),
            'status' => $ticket->getStatus(),
            'priority' => $ticket->getPriority(),
            'category' => $ticket->getCategory(),
            'sla_due_at' => $ticket->getSlaDueAt()->format(\DateTimeInterface::ATOM),
            'sla_breached' => $ticket->isSlaBreached(),
            'requester' => [
                'id' => $requester->getId()->toRfc4122(),
                'email' => $requester->getEmail(),
                'full_name' => $requester->getFullName(),
            ],
            'assignee' => $assignee instanceof User ? [
                'id' => $assignee->getId()->toRfc4122(),
                'email' => $assignee->getEmail(),
                'full_name' => $assignee->getFullName(),
            ] : null,
            'created_at' => $ticket->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $ticket->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeTicketDetail(Ticket $ticket, bool $includeInternal): array
    {
        $comments = [];
        foreach ($ticket->getComments() as $comment) {
            if ($comment->isInternal() && !$includeInternal) {
                continue;
            }
            $comments[] = $this->serializeComment($comment);
        }

        return [
            ...$this->serializeTicketSummary($ticket),
            'description' => $ticket->getDescription(),
            'resolved_at' => $ticket->getResolvedAt()?->format(\DateTimeInterface::ATOM),
            'comments' => $comments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeComment(TicketComment $comment): array
    {
        $author = $comment->getAuthor();

        return [
            'id' => $comment->getId()->toRfc4122(),
            'body' => $comment->getBody(),
            'is_internal' => $comment->isInternal(),
            'author' => [
                'id' => $author->getId()->toRfc4122(),
                'email' => $author->getEmail(),
                'full_name' => $author->getFullName(),
            ],
            'created_at' => $comment->getCreatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
