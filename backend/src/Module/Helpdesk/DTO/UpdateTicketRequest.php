<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class UpdateTicketRequest
{
    public function __construct(
        #[Assert\Choice(choices: ['open', 'in_progress', 'resolved', 'closed'])]
        public ?string $status = null,
        #[Assert\Uuid]
        public ?string $assignee_id = null,
    ) {
    }
}
