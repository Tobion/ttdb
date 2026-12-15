<?php

declare(strict_types=1);

namespace App\Domain\Audit;

use App\Entity\AppUser;
use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Readable names in the audit log ({@see AuditRecordNames}): of the changed records, of the users who made the
 * changes and of the records a change refers to. Loaded in batches: {@see prime()} the entries of a page first,
 * then read the names one by one. Deleted records have no name (null).
 */
final class AuditRecordLabels
{
    /** @var array<string, array<string, string>> entity class => id => name */
    private array $labels = [];

    /** @var array<string, array<string, true>> entity class => ids already looked up */
    private array $loaded = [];

    public function __construct(
        private readonly AuditRecordNames $names,
        private readonly AuditFieldMetadata $fields,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {}

    /**
     * Loads the names of the given entries' records and users (list page).
     *
     * @param iterable<AuditLog> $logs
     */
    public function prime(iterable $logs): void
    {
        $wanted = [];
        foreach ($logs as $log) {
            $wanted[$log->entityClass][] = $log->entityId->toRfc4122();
            if (null !== $log->actorId) {
                $wanted[AppUser::class][] = $log->actorId->toRfc4122();
            }
        }

        $this->load($wanted);
    }

    /**
     * Loads the names of an entry's record and user and of the records its changes refer to (detail page).
     */
    public function primeWithReferences(AuditLog $log): void
    {
        $this->prime([$log]);

        $wanted = [];
        foreach ($this->references($log) as [$class, $id]) {
            $wanted[$class][] = $id;
        }

        $this->load($wanted);
    }

    public function record(AuditLog $log): ?string
    {
        return $this->label($log->entityClass, $log->entityId->toRfc4122());
    }

    public function actor(AuditLog $log): ?string
    {
        return null === $log->actorId ? null : $this->label(AppUser::class, $log->actorId->toRfc4122());
    }

    /**
     * The changes of an entry for display: references to other records by name (else their id), booleans as
     * yes/no; null stays null. A created record has no old values, a deleted one no changes.
     *
     * @return list<array{field: string, old: ?string, new: ?string}>
     */
    public function changes(AuditLog $log): array
    {
        $rows = [];
        foreach (array_keys($log->changes) as $field) {
            if ($this->fields->isEmbedded($log->entityClass, $field)) {
                continue;
            }

            $rows[] = $this->row($log, $field, $log->changes[$field]);
        }

        return $rows;
    }

    /**
     * The changed fields of an entry (list page; without the values, which need no names loaded).
     *
     * @return list<string>
     */
    public function fields(AuditLog $log): array
    {
        return array_values(array_filter(
            array_keys($log->changes),
            fn(string $field): bool => !$this->fields->isEmbedded($log->entityClass, $field),
        ));
    }

    /**
     * The users who made changes, for the filter: name => id.
     *
     * @return array<string, string>
     */
    public function actorChoices(): array
    {
        /** @var list<string> $ids */
        $ids = $this->entityManager
            ->getConnection()
            ->fetchFirstColumn('SELECT DISTINCT actor_id::text FROM audit_log WHERE actor_id IS NOT NULL');
        $this->load([AppUser::class => $ids]);

        $choices = [];
        foreach ($ids as $id) {
            $name = $this->label(AppUser::class, $id) ?? $id;
            $choices[array_key_exists($name, $choices) ? sprintf('%s (%s)', $name, $id) : $name] = $id;
        }

        ksort($choices);

        return $choices;
    }

    private function label(string $class, string $id): ?string
    {
        if (!array_key_exists($id, $this->loaded[$class] ?? [])) {
            $this->load([$class => [$id]]);
        }

        return $this->labels[$class][$id] ?? null;
    }

    /**
     * @param array<string, list<string>> $wanted entity class => ids
     */
    private function load(array $wanted): void
    {
        foreach ($wanted as $class => $ids) {
            $ids = array_values(array_filter(
                array_unique($ids),
                fn(string $id): bool => !array_key_exists($id, $this->loaded[$class] ?? []),
            ));
            if ([] === $ids) {
                continue;
            }

            $this->loaded[$class] = ($this->loaded[$class] ?? []) + array_fill_keys($ids, value: true);
            $this->labels[$class] = ($this->labels[$class] ?? []) + $this->names->names($class, $ids);
        }
    }

    /**
     * The records the changes of an entry refer to (to-one associations).
     *
     * @return list<array{string, string}> [entity class, id]
     */
    private function references(AuditLog $log): array
    {
        $references = [];
        foreach (array_keys($log->changes) as $field) {
            $target = $this->fields->referenceTarget($log->entityClass, $field);
            if (null === $target) {
                continue;
            }

            foreach ($this->stringValues($log, $log->changes[$field]) as $id) {
                $references[] = [$target, $id];
            }
        }

        return $references;
    }

    /**
     * A changed field for display: old (update only) and new value.
     *
     * @return array{field: string, old: ?string, new: ?string}
     */
    private function row(AuditLog $log, string $field, mixed $change): array
    {
        $target = $this->fields->referenceTarget($log->entityClass, $field);
        if (AuditAction::Update === $log->action && is_array($change)) {
            return [
                'field' => $field,
                'old' => $this->display($change[0] ?? null, $target),
                'new' => $this->display($change[1] ?? null, $target),
            ];
        }

        return ['field' => $field, 'old' => null, 'new' => $this->display($change, $target)];
    }

    /**
     * The string values of a change: new value (create) or old and new value (update).
     *
     * @return list<string>
     */
    private function stringValues(AuditLog $log, mixed $change): array
    {
        $values = AuditAction::Update === $log->action && is_array($change) ? array_values($change) : [$change];

        return array_values(array_filter($values, is_string(...)));
    }

    private function display(mixed $value, ?string $target): ?string
    {
        return match (true) {
            null === $value => null,
            is_bool($value) => $this->translator->trans($value ? 'audit.yes' : 'audit.no', [], 'admin'),
            null !== $target && is_string($value) => $this->label($target, $value) ?? $value,
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, \JSON_UNESCAPED_UNICODE),
        };
    }
}
