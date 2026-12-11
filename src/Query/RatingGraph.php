<?php

declare(strict_types=1);

namespace App\Query;

use App\Domain\Rating\EloRangeTable;

/**
 * The rating history as an SVG line chart (SPEC §2.5), computed here so the template only draws: one point per
 * day (x by date), season boundaries, resets (TK classification changes) marked, and the classification each
 * rating corresponds to as horizontal bands (Elo ranges).
 */
final readonly class RatingGraph
{
    public const int WIDTH = 720;
    public const int HEIGHT = 220;
    private const int LEFT = 44;
    private const int RIGHT = 28;
    private const int TOP = 12;
    private const int BOTTOM = 24;
    private const int STEP = 100;

    public int $current;
    public int $highest;
    public int $lowest;
    public int $axisMin;
    public int $axisMax;

    /**
     * @param non-empty-list<RatingPoint> $points by day
     */
    public function __construct(
        public array $points,
        public EloRangeTable $ranges,
    ) {
        $ratings = [];

        foreach ($points as $point) {
            $ratings[] = $point->rating;
            $ratings[] = $point->ratingBefore;
        }

        $this->current = $points[count($points) - 1]->rating;
        $this->highest = max(array_map(static fn(RatingPoint $point): int => $point->rating, $points));
        $this->lowest = min(array_map(static fn(RatingPoint $point): int => $point->rating, $points));
        $this->axisMin = (int) (floor(min($ratings) / self::STEP) * self::STEP);
        $this->axisMax = max($this->axisMin + self::STEP, (int) (ceil(max($ratings) / self::STEP) * self::STEP));
    }

    /**
     * The line: before and after each day (a reset jumps before the day's games).
     */
    public function polyline(): string
    {
        $coordinates = [];

        foreach ($this->points as $index => $point) {
            $x = $this->x($point->day);

            if (0 === $index || $point->reset) {
                $coordinates[] = $this->format($x, $this->y($point->ratingBefore));
            }

            $coordinates[] = $this->format($x, $this->y($point->rating));
        }

        return implode(' ', $coordinates);
    }

    /**
     * The classifications whose Elo range overlaps the axis, as bands (alternately shaded) labelled at the right.
     *
     * @return list<array{y: float, height: float, label: string, shaded: bool}>
     */
    public function bands(): array
    {
        $bands = [];
        $values = array_keys($this->ranges->rows);

        foreach ($values as $index => $classification) {
            $min = $this->ranges->rows[$classification][0] ?? $this->axisMin;
            $next = $values[$index + 1] ?? null;
            $max = null === $next ? $this->axisMax : (int) $this->ranges->rows[$next][0];
            $from = max($min, $this->axisMin);
            $to = min($max, $this->axisMax);

            if ($from >= $to) {
                continue;
            }

            $bands[] = [
                'y' => $this->y($to),
                'height' => round($this->y($from) - $this->y($to), precision: 1),
                'label' => (string) $classification,
                'shaded' => 0 === ($classification % 2),
            ];
        }

        return $bands;
    }

    /**
     * Every day as a point with a tooltip text.
     *
     * @return list<array{x: float, y: float, point: RatingPoint}>
     */
    public function dots(): array
    {
        return array_map(fn(RatingPoint $point): array => [
            'x' => $this->x($point->day),
            'y' => $this->y($point->rating),
            'point' => $point,
        ], $this->points);
    }

    /**
     * @return list<array{x: float, y: float, label: string}> the y axis every 100 points
     */
    public function ticks(): array
    {
        $ticks = [];

        for ($value = $this->axisMin; $value <= $this->axisMax; $value += self::STEP) {
            $ticks[] = ['x' => (float) self::LEFT, 'y' => $this->y($value), 'label' => (string) $value];
        }

        return $ticks;
    }

    /**
     * @return list<array{x: float, label: string}> a line where a season starts, labelled with its name if it fits
     */
    public function seasons(): array
    {
        $seasons = [];
        $previous = null;

        foreach ($this->points as $point) {
            if ($point->season === $previous) {
                continue;
            }

            $seasons[] = ['x' => $this->x($point->day), 'label' => $point->season];
            $previous = $point->season;
        }

        // Only as many labels as fit (about one per 60 px), always the newest; the lines for all.
        $every = (int) max(1, ceil((count($seasons) * 60) / $this->plotWidth()));

        $last = count($seasons) - 1;
        // The newest label is right-aligned near the end: no other label may start within ~100 px of it.
        $newestEnd = min($seasons[$last]['x'] + 50, $this->right()) - 100;

        foreach ($seasons as $index => $season) {
            if ($index === $last || 0 === (($last - $index) % $every) && $season['x'] <= $newestEnd) {
                continue;
            }

            $seasons[$index]['label'] = '';
        }

        return $seasons;
    }

    /**
     * @return list<array{x: float, y: float, rating: int, day: \DateTimeImmutable}>
     */
    public function resets(): array
    {
        $resets = [];

        foreach ($this->points as $point) {
            if (!$point->reset) {
                continue;
            }

            $resets[] = [
                'x' => $this->x($point->day),
                'y' => $this->y($point->ratingBefore),
                'rating' => $point->ratingBefore,
                'day' => $point->day,
            ];
        }

        return $resets;
    }

    /**
     * @return array{x: float, y: float}
     */
    public function last(): array
    {
        $point = $this->points[count($this->points) - 1];

        return ['x' => $this->x($point->day), 'y' => $this->y($point->rating)];
    }

    public function bottom(): float
    {
        return (float) (self::HEIGHT - self::BOTTOM);
    }

    public function top(): float
    {
        return (float) self::TOP;
    }

    public function left(): float
    {
        return (float) self::LEFT;
    }

    public function right(): float
    {
        return (float) (self::WIDTH - self::RIGHT);
    }

    private function x(\DateTimeImmutable $day): float
    {
        $first = $this->points[0]->day->getTimestamp();
        $span = $this->points[count($this->points) - 1]->day->getTimestamp() - $first;

        if (0 === $span) {
            return self::LEFT + ($this->plotWidth() / 2);
        }

        return round(self::LEFT + ((($day->getTimestamp() - $first) / $span) * $this->plotWidth()), precision: 1);
    }

    private function y(int $rating): float
    {
        $height = self::HEIGHT - self::TOP - self::BOTTOM;

        return round(
            self::TOP + ((($this->axisMax - $rating) / ($this->axisMax - $this->axisMin)) * $height),
            precision: 1,
        );
    }

    private function plotWidth(): int
    {
        return self::WIDTH - self::LEFT - self::RIGHT;
    }

    private function format(float $x, float $y): string
    {
        return sprintf('%.1F,%.1F', $x, $y);
    }
}
