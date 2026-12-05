<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Category;
use App\Entity\Competition;
use Symfony\Component\Validator\Constraints as Assert;

final class CategoryData
{
    #[Assert\NotNull]
    public ?Competition $competition = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?int $sort = 1;

    public static function fromEntity(Category $category): self
    {
        $data = new self();
        $data->competition = $category->competition;
        $data->name = $category->name;
        $data->sort = $category->sort;

        return $data;
    }

    public function createEntity(): Category
    {
        return new Category(
            $this->competition ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $this->name,
            (int) $this->sort,
        );
    }

    public function applyTo(Category $category): void
    {
        $category->change((string) $this->name, (int) $this->sort);
    }
}
