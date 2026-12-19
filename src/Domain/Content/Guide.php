<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * The user guides in `docs/` (German Markdown), shown in the app: all of them publicly under the help (`/help`,
 * the overview `hilfe.md`, the others at `/help/{slug}`), the TK guide also in the administration, the club admin
 * guide in the club administration.
 */
enum Guide: string
{
    case Help = 'hilfe.md';
    case Results = 'resultate-anleitung.md';
    case ClubAdmin = 'club-admin-anleitung.md';
    case Tk = 'tk-anleitung.md';
    case Calendar = 'kalender.md';

    /**
     * The URL segment under `/help`; null for the overview, which is `/help` itself.
     */
    public function slug(): ?string
    {
        return match ($this) {
            self::Help => null,
            self::Results => 'results',
            self::ClubAdmin => 'club-admin',
            self::Tk => 'tk',
            self::Calendar => 'calendar',
        };
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $guide) {
            if ($guide->slug() === $slug) {
                return $guide;
            }
        }

        return null;
    }
}
