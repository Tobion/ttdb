<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\ContentBlock;
use Symfony\Component\Validator\Constraints as Assert;

final class ContentBlockData
{
    #[Assert\Length(max: 20_000)]
    public ?string $body = null;

    public static function fromEntity(ContentBlock $block): self
    {
        $data = new self();
        $data->body = $block->body;

        return $data;
    }
}
