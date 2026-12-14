<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateTicketCommentRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Comment body is required.')]
        #[Assert\Length(min: 1, max: 5000)]
        public string $body = '',
        public bool $is_internal = false,
    ) {
    }
}
