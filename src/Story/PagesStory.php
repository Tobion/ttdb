<?php

declare(strict_types=1);

namespace App\Story;

use App\Domain\Player\RegistrationConfirmer;
use App\Entity\AppUser;
use App\Entity\Competition;
use App\Entity\Team;
use App\Factory\AppUserFactory;
use App\Factory\CategoryFactory;
use App\Factory\ClassificationFactory;
use App\Factory\ClubFactory;
use App\Factory\CompetitionFactory;
use App\Factory\MatchGroupFactory;
use App\Factory\PlayerRegistrationFactory;
use App\Factory\SeasonFactory;
use App\Factory\TeamFactory;
use App\Factory\VenueFactory;
use Override;
use Zenstruck\Foundry\Story;

/**
 * Small but complete data set for page smoke tests: every list has entries in every state (pending and
 * confirmed registrations, provisional classification, venue, blocked date, TK and club admin).
 * Much faster than {@see AppStory}.
 */
final class PagesStory extends Story
{
    public function __construct(
        private readonly RegistrationConfirmer $registrationConfirmer,
    ) {}

    public static function tk(): AppUser
    {
        return self::asUser(self::get('tk'));
    }

    public static function clubAdmin(): AppUser
    {
        return self::asUser(self::get('clubAdmin'));
    }

    #[Override]
    public function build(): void
    {
        $previous = SeasonFactory::new()->forYear(2026)->create();
        $season = SeasonFactory::new()->forYear(2027)->current()->create();
        $season->addBlockedDate(new \DateTimeImmutable('2027-12-20'), new \DateTimeImmutable('2028-01-07'), 'Ferien');

        $club = ClubFactory::createOne(['slug' => 'muster']);
        VenueFactory::createOne(['club' => $club]);
        $this->addState('club', $club);
        $this->addState('tk', AppUserFactory::new()->tk()->create(['email' => 'tk@example.com']));
        $this->addState('clubAdmin', AppUserFactory::new()->adminOf($club)->create(['email' => 'chef@example.com']));

        $confirmed = PlayerRegistrationFactory::createOne(['club' => $club, 'season' => $previous]);
        $this->registrationConfirmer->confirm($confirmed);
        ClassificationFactory::createOne(['player' => $confirmed->player, 'season' => $previous, 'value' => 7]);

        $pending = PlayerRegistrationFactory::createOne(['club' => $club, 'season' => $season]);
        ClassificationFactory::createOne(['player' => $pending->player, 'season' => $season, 'provisional' => true]);

        $league = CompetitionFactory::createOne(['season' => $season]);
        $this->addState('league', $league);
        $cup = CompetitionFactory::new()->cup()->create(['season' => $season]);
        $this->addState('cup', $cup);
        // Not assigned to a category yet: the club admin may still change it.
        $this->addState('cupTeam', TeamFactory::createOne([
            'competition' => $cup,
            'club' => $club,
            'number' => 1,
            'slug' => 'muster-1',
        ]));
        $group = MatchGroupFactory::createOne(['category' => CategoryFactory::new([
            'competition' => $league,
            'name' => 'Kategorie A',
        ])]);
        $team = TeamFactory::createOne([
            'competition' => $league,
            'club' => $club,
            'number' => 1,
            'slug' => 'muster-1',
        ]);
        $team->replacePlayers([$pending->player]);
        $team->assignTo($group->category, $group);
        $this->addState('team', $team);
    }

    public static function team(): Team
    {
        return self::asTeam(self::get('team'));
    }

    public static function cupTeam(): Team
    {
        return self::asTeam(self::get('cupTeam'));
    }

    private static function asTeam(mixed $team): Team
    {
        return $team instanceof Team ? $team : throw new \LogicException('Story state is not a team.');
    }

    public static function league(): Competition
    {
        return self::asCompetition(self::get('league'));
    }

    private static function asCompetition(mixed $competition): Competition
    {
        return $competition instanceof Competition
            ? $competition
            : throw new \LogicException('Story state is not a competition.');
    }

    private static function asUser(mixed $user): AppUser
    {
        if (!$user instanceof AppUser) {
            throw new \LogicException('Story state is not a user.');
        }

        return $user;
    }
}
