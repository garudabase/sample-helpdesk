<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\Entity;

use App\Module\Auth\Entity\User;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'tickets')]
#[ORM\Index(columns: ['requester_id'], name: 'idx_tickets_requester_id')]
#[ORM\Index(columns: ['status', 'priority'], name: 'idx_tickets_status_priority')]
class Ticket
{
    public const string STATUS_OPEN = 'open';
    public const string STATUS_IN_PROGRESS = 'in_progress';
    public const string STATUS_RESOLVED = 'resolved';
    public const string STATUS_CLOSED = 'closed';

    public const string PRIORITY_LOW = 'low';
    public const string PRIORITY_MEDIUM = 'medium';
    public const string PRIORITY_HIGH = 'high';
    public const string PRIORITY_CRITICAL = 'critical';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    #[ORM\Column(length: 24, unique: true)]
    private string $ticketNumber;

    #[ORM\Column(length: 180)]
    private string $subject;

    #[ORM\Column(type: Types::TEXT)]
    private string $description;

    #[ORM\Column(length: 24)]
    private string $status = self::STATUS_OPEN;

    #[ORM\Column(length: 24)]
    private string $priority = self::PRIORITY_MEDIUM;

    #[ORM\Column(length: 60)]
    private string $category = 'general';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $requester;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $assignee = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $slaDueAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $resolvedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, TicketComment> */
    #[ORM\OneToMany(targetEntity: TicketComment::class, mappedBy: 'ticket', cascade: ['remove'])]
    #[ORM\OrderBy(['createdAt' => 'ASC'])]
    private Collection $comments;

    public function __construct(
        User $requester,
        string $subject,
        string $description,
        string $priority = self::PRIORITY_MEDIUM,
        string $category = 'general',
    ) {
        $now = new \DateTimeImmutable();
        $this->id = Uuid::v7();
        $this->ticketNumber = 'HD-'.$now->format('Y').'-'.strtoupper(bin2hex(random_bytes(3)));
        $this->requester = $requester;
        $this->subject = $subject;
        $this->description = $description;
        $this->priority = $priority;
        $this->category = $category;
        $this->createdAt = $now;
        $this->updatedAt = $now;
        $this->slaDueAt = $this->computeSlaDueAt($now, $priority);
        $this->comments = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getTicketNumber(): string
    {
        return $this->ticketNumber;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->updatedAt = new \DateTimeImmutable();
        if (self::STATUS_RESOLVED === $status && null === $this->resolvedAt) {
            $this->resolvedAt = $this->updatedAt;
        }
    }

    public function getPriority(): string
    {
        return $this->priority;
    }

    public function getCategory(): string
    {
        return $this->category;
    }

    public function getRequester(): User
    {
        return $this->requester;
    }

    public function getAssignee(): ?User
    {
        return $this->assignee;
    }

    public function setAssignee(?User $assignee): void
    {
        $this->assignee = $assignee;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getSlaDueAt(): \DateTimeImmutable
    {
        return $this->slaDueAt;
    }

    public function isSlaBreached(): bool
    {
        if (\in_array($this->status, [self::STATUS_RESOLVED, self::STATUS_CLOSED], true)) {
            return false;
        }

        return $this->slaDueAt < new \DateTimeImmutable();
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * @return Collection<int, TicketComment>
     */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    private function computeSlaDueAt(\DateTimeImmutable $from, string $priority): \DateTimeImmutable
    {
        return match ($priority) {
            self::PRIORITY_CRITICAL => $from->modify('+2 hours'),
            self::PRIORITY_HIGH => $from->modify('+8 hours'),
            self::PRIORITY_LOW => $from->modify('+72 hours'),
            default => $from->modify('+24 hours'),
        };
    }
}
