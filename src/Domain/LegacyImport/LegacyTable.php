<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

/**
 * The tables of the old app's database (one database per season), with the order the import reads them in.
 */
enum LegacyTable: string
{
    case Clubs = 'Clubs';
    case Venues = 'Spiellokale';
    case HallSlots = 'Hallentermine';
    case Officials = 'Offizielle';
    case Players = 'Spieler';
    case RegularPlayers = 'Spielerstatus';
    case Groups = 'Spielgruppen';
    case Teams = 'Mannschaften';
    case Events = 'Events';
    case LeagueMatches = 'MMMatches';
    case CupTeams = 'MCMann';
    case CupMatches = 'MCMatches';
    case Games = 'Spielresultate';
    case Participants = 'Teilnehmer';

    public function orderBy(): string
    {
        return match ($this) {
            self::Clubs => 'ClNr',
            self::Venues => 'SlNr',
            self::HallSlots => 'HtNr',
            self::Officials, self::RegularPlayers => 'Nummer',
            self::Players => 'LizNr',
            self::Groups => 'SgNr',
            self::Teams => 'MaInd',
            self::Events => 'EvNr',
            self::LeagueMatches => 'MMEvNr',
            self::CupTeams => 'CMInd',
            self::CupMatches => 'MCEvNr',
            // Storage order: the old league form wrote the singles in game order.
            self::Games => 'SrNr',
            self::Participants => 'TlnInd',
        };
    }
}
