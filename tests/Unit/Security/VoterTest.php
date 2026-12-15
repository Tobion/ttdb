<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Entity\AppUser;
use App\Entity\Club;
use App\Entity\Person;
use App\Entity\Region;
use App\Security\Voter\ClubVoter;
use App\Security\Voter\ContactDataVoter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

final class VoterTest extends TestCase
{
    #[Test]
    public function clubAdminMayManageOnlyOwnClub(): void
    {
        $own = new Club(self::region(), 'TTC Eins', 'Eins', 'eins');
        $other = new Club(self::region(), 'TTC Zwei', 'Zwei', 'zwei');
        $user = self::user();
        $user->makeAdminOf($own);
        $voter = new ClubVoter();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(self::token($user), $own, [ClubVoter::MANAGE]));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(self::token($user), $other, [ClubVoter::MANAGE]));
        self::assertContains(AppUser::ROLE_CLUB_ADMIN, $user->getRoles());
    }

    #[Test]
    public function tkMayManageEveryClub(): void
    {
        $user = self::user();
        $user->grantTk();

        $vote = new ClubVoter()->vote(
            self::token($user),
            new Club(self::region(), 'TTC Eins', 'Eins', 'eins'),
            [ClubVoter::MANAGE],
        );

        self::assertSame(VoterInterface::ACCESS_GRANTED, $vote);
        self::assertSame([AppUser::ROLE_USER, AppUser::ROLE_TK], $user->getRoles());
    }

    #[Test]
    public function regularUserMayNotManageClubs(): void
    {
        $vote = new ClubVoter()->vote(
            self::token(self::user()),
            new Club(self::region(), 'TTC Eins', 'Eins', 'eins'),
            [
                ClubVoter::MANAGE,
            ],
        );

        self::assertSame(VoterInterface::ACCESS_DENIED, $vote);
    }

    #[Test]
    public function onlyLoggedInUsersSeeContactData(): void
    {
        $voter = new ContactDataVoter();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote(
            self::token(self::user()),
            null,
            [
                ContactDataVoter::VIEW,
            ],
        ));
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), null, [ContactDataVoter::VIEW]));
    }

    private static function user(): AppUser
    {
        return new AppUser(new Person('Anna', 'Muster'), 'anna@example.com');
    }

    private static function token(AppUser $user): UsernamePasswordToken
    {
        return new UsernamePasswordToken($user, 'main', $user->getRoles());
    }

    private static function region(): Region
    {
        return new Region('SFFS Tischtennis Region Zürich', 'Zürich', 'zh');
    }
}
