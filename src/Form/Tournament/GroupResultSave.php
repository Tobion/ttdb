<?php

declare(strict_types=1);

namespace App\Form\Tournament;

use Symfony\Component\Form\FormInterface;

/**
 * Outcome of saving a tournament group's results ({@see GroupResultEntry::save()}).
 */
final readonly class GroupResultSave
{
    private function __construct(
        public bool $saved,
        /** the form to show again (with errors; refreshed with the current games after a conflict) */
        public ?FormInterface $form = null,
        /** this save completed the group */
        public bool $completed = false,
    ) {}

    public static function saved(bool $completed): self
    {
        return new self(true, completed: $completed);
    }

    public static function failed(FormInterface $form): self
    {
        return new self(false, $form);
    }
}
