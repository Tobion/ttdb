<?php

declare(strict_types=1);

namespace App\Command;

use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\Option;

/**
 * Input of {@see CreateUserCommand}.
 */
final class CreateUserInput
{
    #[Argument(description: 'Login email address')]
    public string $email;

    #[Argument(description: 'First name')]
    public string $firstName;

    #[Argument(description: 'Last name')]
    public string $lastName;

    #[Option(description: 'Grant TK rights (full administration)')]
    public bool $tk = false;

    #[Option(description: 'Make the user club admin (TK-Chef) of the club with this slug')]
    public ?string $club = null;
}
