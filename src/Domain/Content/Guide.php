<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * The user guides in `docs/` (German Markdown), shown in the app: the TK guide in the administration, the
 * club admin guide in the club administration.
 */
enum Guide: string
{
    case Tk = 'tk-anleitung.md';
    case ClubAdmin = 'club-admin-anleitung.md';
}
