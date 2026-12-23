<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Person;
use PHPUnit\Framework\Assert;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Checks a result e-mail (SPEC §2.2.3, §2.3): one to all, the recipients only in the envelope.
 */
final class ResultMail
{
    /**
     * @param list<Person> $persons the recipients, in any order
     */
    public static function assertSentTo(array $persons, string $subject, ?MessageEvent $event): Email
    {
        Assert::assertNotNull($event, 'No e-mail was sent.');
        $email = $event->getMessage();
        Assert::assertInstanceOf(Email::class, $email);
        Assert::assertSame($subject, $email->getSubject());

        $expected = array_map(static fn(Person $person): string => (string) $person->email, $persons);
        Assert::assertNotContains('', $expected);
        Assert::assertEqualsCanonicalizing($expected, array_map(
            static fn(Address $address): string => $address->getAddress(),
            $event->getEnvelope()->getRecipients(),
        ));

        // Nobody sees the others' addresses; the no-reply address is shown but gets no copy.
        Assert::assertEquals($email->getFrom(), $email->getTo());
        Assert::assertSame([], [...$email->getCc(), ...$email->getBcc()]);

        foreach ($expected as $address) {
            Assert::assertStringNotContainsString($address, $email->toString());
        }

        return $email;
    }
}
