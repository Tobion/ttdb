<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Domain\Content\DefaultText;
use App\Entity\ContentBlock;
use Symfony\Component\Validator\Constraints as Assert;

final class ContentBlockData
{
    #[Assert\Length(max: 20_000)]
    public ?string $body = null;

    public static function fromEntity(ContentBlock $block): self
    {
        $data = new self();
        // An empty text that has a default (privacy statement) starts from the default.
        $data->body = null === $block->body || '' === trim($block->body) ? DefaultText::for($block->key) : $block->body;

        return $data;
    }
}
