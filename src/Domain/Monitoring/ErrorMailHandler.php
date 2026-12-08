<?php

declare(strict_types=1);

namespace App\Domain\Monitoring;

use Monolog\Handler\MailHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Monolog\Processor\PsrLogMessageProcessor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Emails application errors (with the log messages of the request leading up to them) to the addresses in
 * ERROR_MAIL_TO (comma-separated). Wired in production only (config/packages/monolog.yaml: fingers crossed
 * and deduplication in front); without recipients it handles nothing.
 */
final class ErrorMailHandler extends MailHandler
{
    private const int SUBJECT_MAX_LENGTH = 150;

    /** @var list<string> */
    private readonly array $recipients;

    /**
     * @param array<array-key, string> $recipients
     */
    public function __construct(
        private readonly MailerInterface $mailer,
        #[Autowire(env: 'csv:ERROR_MAIL_TO')]
        array $recipients,
        #[Autowire(env: 'MAILER_SENDER')]
        private readonly string $sender,
    ) {
        // All levels, so the request's preceding messages are included; sent only for batches with an error.
        parent::__construct(Level::Debug);
        // Fills placeholders like "{command}" in messages (as the other production handlers do).
        $this->pushProcessor(new PsrLogMessageProcessor());
        $this->recipients = array_values(array_filter(
            array_map(trim(...), $recipients),
            static fn(string $address): bool => '' !== $address,
        ));
    }

    #[\Override]
    public function isHandling(LogRecord $record): bool
    {
        return [] !== $this->recipients && parent::isHandling($record);
    }

    #[\Override]
    public function handle(LogRecord $record): bool
    {
        return !$record->level->isLowerThan(Level::Error) && parent::handle($record);
    }

    #[\Override]
    public function handleBatch(array $records): void
    {
        if ([] === $this->recipients) {
            return;
        }

        // Only batches with an error (the deduplication handler also flushes batches without one).
        foreach ($records as $record) {
            if ($record->level->isLowerThan(Level::Error)) {
                continue;
            }

            parent::handleBatch($records);

            return;
        }
    }

    /**
     * @param non-empty-array<array-key, LogRecord> $records
     */
    #[\Override]
    protected function send(string $content, array $records): void
    {
        if ([] === $this->recipients) {
            return;
        }

        $message = $this->getHighestRecord($records)->message;
        $subject =
            'Fehler: '
            . (
                mb_strlen($message) > self::SUBJECT_MAX_LENGTH
                    ? mb_substr($message, start: 0, length: self::SUBJECT_MAX_LENGTH - 1) . '…'
                    : $message
            );

        $email = new Email()
            ->from(Address::create($this->sender))
            ->to(...$this->recipients)
            ->subject($subject);

        $this->isHtmlBody($content) ? $email->html($content) : $email->text($content);
        $this->mailer->send($email);
    }
}
