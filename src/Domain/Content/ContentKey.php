<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * The editable texts of the site (SPEC §2.7): one row per key in `content_block`.
 */
enum ContentKey: string
{
    /** Shown on the start page above the season links (announcements, links to documents). */
    case Home = 'home';

    /** The contact page linked in the footer (who to contact for what: TK, results, registrations). */
    case Contact = 'contact';
}
