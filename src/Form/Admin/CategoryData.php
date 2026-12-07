<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Entity\Category;
use App\Entity\Competition;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class CategoryData
{
    /** The edited category (null: new). */
    public ?Category $category = null;

    #[Assert\NotNull]
    public ?Competition $competition = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    public ?string $name = null;

    #[Assert\NotNull]
    public ?int $sort = 1;

    /** Tournament: classification range for the automatic assignment (SPEC §2.3). */
    #[Assert\Range(min: 1, max: 99)]
    public ?int $classificationMin = null;

    #[Assert\Range(min: 1, max: 99)]
    public ?int $classificationMax = null;

    /**
     * The classification ranges of a tournament's categories must not overlap (SPEC §2.3).
     */
    #[Assert\Callback]
    public function validateRangeOverlap(ExecutionContextInterface $context): void
    {
        if (
            null !== $this->classificationMax
            && (null === $this->classificationMin || $this->classificationMax < $this->classificationMin)
        ) {
            $context->buildViolation('category.classification_range')->atPath('classificationMax')->addViolation();

            return;
        }

        if (null === $this->competition || null === $this->classificationMin) {
            return;
        }

        foreach ($this->competition->categories as $other) {
            if (
                $other === $this->category
                || null === $other->classificationMin
                || null !== $this->classificationMax && $other->classificationMin > $this->classificationMax
                || null !== $other->classificationMax && $this->classificationMin > $other->classificationMax
            ) {
                continue;
            }

            $context
                ->buildViolation('category.classification_overlap')
                ->setParameter('%category%', $other->name)
                ->atPath('classificationMin')
                ->addViolation();
        }
    }

    public static function fromEntity(Category $category): self
    {
        $data = new self();
        $data->category = $category;
        $data->competition = $category->competition;
        $data->name = $category->name;
        $data->sort = $category->sort;
        $data->classificationMin = $category->classificationMin;
        $data->classificationMax = $category->classificationMax;

        return $data;
    }

    public function createEntity(): Category
    {
        $category = new Category(
            $this->competition ?? throw new \LogicException('Validated form data is incomplete.'),
            (string) $this->name,
            (int) $this->sort,
        );
        $this->applyTo($category);

        return $category;
    }

    public function applyTo(Category $category): void
    {
        $category->change((string) $this->name, (int) $this->sort);
        $category->changeClassificationRange($this->classificationMin, $this->classificationMax);
    }
}
