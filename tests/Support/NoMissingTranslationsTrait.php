<?php

declare(strict_types=1);

namespace App\Tests\Support;

use PHPUnit\Framework\Assert;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Translation\DataCollector\TranslationDataCollector;
use Symfony\Component\Translation\DataCollectorTranslator;
use Symfony\Component\VarDumper\Cloner\Data;

/**
 * Fails if the last request rendered a message key without German translation (e.g. a form label in
 * the wrong translation domain). Call `$client->enableProfiler()` before the request.
 */
trait NoMissingTranslationsTrait
{
    private static function assertNoMissingTranslations(KernelBrowser $client): void
    {
        $profile = $client->getProfile();

        if (false === $profile || null === $profile) {
            Assert::fail('Call $client->enableProfiler() before the request.');
        }

        $collector = $profile->getCollector('translation');
        Assert::assertInstanceOf(TranslationDataCollector::class, $collector);

        Assert::assertSame(
            0,
            $collector->getCountMissings(),
            sprintf('Untranslated messages on the page: %s', self::describeMissing($collector->getMessages())),
        );
    }

    private static function describeMissing(mixed $messages): string
    {
        if ($messages instanceof Data) {
            return self::describeMissing($messages->getValue(true));
        }

        $missing = array_filter(
            is_array($messages) ? $messages : [],
            static fn(mixed $message): bool => (
                is_array($message)
                && DataCollectorTranslator::MESSAGE_MISSING === ($message['state'] ?? null)
            ),
        );

        return (string) json_encode(array_map(static fn(mixed $message): mixed => (
            is_array($message) ? [$message['domain'] ?? null, $message['id'] ?? null] : null
        ), array_values($missing)));
    }
}
