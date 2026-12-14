<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\DTO;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class CreateTicketRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Subject is required.')]
        #[Assert\Length(min: 3, max: 180)]
        public string $subject = '',
        #[Assert\NotBlank(message: 'Description is required.')]
        #[Assert\Length(min: 5, max: 5000)]
        public string $description = '',
        #[Assert\Choice(choices: ['low', 'medium', 'high', 'critical'])]
        public string $priority = 'medium',
        #[Assert\Choice(choices: ['general', 'billing', 'access', 'bug', 'feature'])]
        public string $category = 'general',
    ) {
    }
}
