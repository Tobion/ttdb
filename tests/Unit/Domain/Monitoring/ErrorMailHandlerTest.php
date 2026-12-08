<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Monitoring;

use App\Domain\Monitoring\ErrorMailHandler;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

final class ErrorMailHandlerTest extends TestCase
{
    /** @var list<RawMessage> */
    private array $sent = [];

    #[Test]
    public function emailsErrorsToAllConfiguredRecipients(): void
    {
        $handler = $this->handler([' dev@example.ch', 'tk@example.ch ', '']);

        $handler->handleBatch([
            self::record(Level::Info, 'Matched route "app_match_show".'),
            self::record(Level::Critical, 'Uncaught PHP Exception RuntimeException: "Database down"'),
        ]);

        self::assertCount(1, $this->sent);
        $email = $this->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(
            ['dev@example.ch', 'tk@example.ch'],
            array_map(static fn(Address $address): string => $address->getAddress(), $email->getTo()),
        );
        self::assertSame('noreply@example.ch', $email->getFrom()[0]->getAddress());
        self::assertSame('Fehler: Uncaught PHP Exception RuntimeException: "Database down"', $email->getSubject());
        self::assertStringContainsString('Database down', (string) $email->getHtmlBody());
        self::assertStringContainsString('Matched route', (string) $email->getHtmlBody(), 'context of the request');
    }

    #[Test]
    public function longMessagesAreShortenedInTheSubject(): void
    {
        $this->handler(['dev@example.ch'])->handle(self::record(Level::Error, str_repeat('x', 300)));

        $email = $this->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(150 + mb_strlen('Fehler: '), mb_strlen((string) $email->getSubject()));
    }

    #[Test]
    public function withoutRecipientsNothingIsSent(): void
    {
        $handler = $this->handler([]);
        $record = self::record(Level::Critical, 'Something failed');

        self::assertFalse($handler->isHandling($record));
        $handler->handle($record);
        $handler->handleBatch([$record]);

        self::assertSame([], $this->sent);
    }

    #[Test]
    public function batchesWithoutAnErrorAreNotSent(): void
    {
        // E.g. the mailer's own debug messages, flushed later by the deduplication handler
        $this->handler(['dev@example.ch'])->handleBatch([
            self::record(Level::Debug, 'Email transport stopping'),
            self::record(Level::Warning, 'Something odd'),
        ]);

        self::assertSame([], $this->sent);
    }

    #[Test]
    public function placeholdersInMessagesAreFilledIn(): void
    {
        $this->handler(['dev@example.ch'])->handle(new LogRecord(
            new \DateTimeImmutable(),
            'console',
            Level::Error,
            'Error thrown while running command "{command}".',
            ['command' => 'app:import'],
        ));

        $email = $this->sent[0];
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Fehler: Error thrown while running command "app:import".', $email->getSubject());
    }

    #[Test]
    public function warningsAreNotSent(): void
    {
        $handler = $this->handler(['dev@example.ch']);

        $handler->handle(self::record(Level::Warning, 'Deprecated call'));

        self::assertSame([], $this->sent);
    }

    /**
     * @param list<string> $recipients
     */
    private function handler(array $recipients): ErrorMailHandler
    {
        $mailer = new class($this->sent) implements MailerInterface {
            /**
             * @param list<RawMessage> $sent
             */
            public function __construct(
                private array &$sent,
            ) {}

            #[\Override]
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };

        return new ErrorMailHandler($mailer, $recipients, 'Firmensport TT <noreply@example.ch>');
    }

    private static function record(Level $level, string $message): LogRecord
    {
        return new LogRecord(new \DateTimeImmutable(), 'app', $level, $message);
    }
}
