<?php

declare(strict_types=1);

namespace App\Module\Helpdesk\Security;

use App\Module\Auth\Entity\User;
use App\Module\Helpdesk\Entity\Ticket;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @extends Voter<string, Ticket>
 */
final class TicketVoter extends Voter
{
    public const string VIEW = 'ticket:view';
    public const string COMMENT = 'ticket:comment';
    public const string INTERNAL_NOTE = 'ticket:internal_note';
    public const string ASSIGN = 'ticket:assign';
    public const string RESOLVE = 'ticket:resolve';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $subject instanceof Ticket && \in_array($attribute, [
            self::VIEW,
            self::COMMENT,
            self::INTERNAL_NOTE,
            self::ASSIGN,
            self::RESOLVE,
        ], true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if (\in_array('ROLE_SUPER_ADMIN', $user->getRoles(), true)) {
            return true;
        }

        $perms = $user->getPermissionCodes();
        $isRequester = $subject->getRequester()->getId()->equals($user->getId());

        return match ($attribute) {
            self::VIEW, self::COMMENT => $isRequester || \in_array('tickets:read_all', $perms, true),
            self::INTERNAL_NOTE => \in_array('tickets:internal_note', $perms, true),
            self::ASSIGN => \in_array('tickets:assign', $perms, true),
            self::RESOLVE => \in_array('tickets:resolve', $perms, true),
            default => false,
        };
    }
}
