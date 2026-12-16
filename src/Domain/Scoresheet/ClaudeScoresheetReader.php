<?php

declare(strict_types=1);

namespace App\Domain\Scoresheet;

use Anthropic\Beta\Messages\BetaBase64ImageSource;
use Anthropic\Beta\Messages\BetaBase64ImageSource\MediaType;
use Anthropic\Beta\Messages\BetaImageBlockParam;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads scoresheet photos with Claude (one Messages API request, structured output). The server-side
 * refusal fallback lets another model answer if Claude Sonnet 5.5 declines.
 */
final class ClaudeScoresheetReader implements ScoresheetReader
{
    public const string MODEL = 'claude-sonnet-5-5';

    /** USD per million tokens of {@see MODEL} (input, output) – for cost estimates only. */
    public const array PRICE_PER_MILLION = [2.0, 10.0];

    public static function estimatedCost(int $inputTokens, int $outputTokens): float
    {
        return (($inputTokens * self::PRICE_PER_MILLION[0]) + ($outputTokens * self::PRICE_PER_MILLION[1])) / 1_000_000;
    }

    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Decided 2026-12-05 (cost); measure with the evaluation set before changing. */
    private const string EFFORT = 'medium';

    private ?Client $client = null;

    public function __construct(
        #[Autowire('%env(ANTHROPIC_API_KEY)%')]
        #[\SensitiveParameter]
        private readonly string $apiKey,
    ) {}

    #[\Override]
    public function isAvailable(): bool
    {
        return '' !== $this->apiKey;
    }

    #[\Override]
    public function read(string $image, string $mediaType, ScoresheetContext $context): ScoresheetReading
    {
        $message = $this->ask(
            $image,
            $mediaType,
            ScoresheetPrompt::SYSTEM,
            ScoresheetPrompt::context($context),
            ScoresheetPrompt::schema(),
        );

        return ScoresheetReadingParser::parse(
            self::answer($message),
            $message->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
        );
    }

    #[\Override]
    public function readGroup(string $image, string $mediaType, GroupSheetContext $context): GroupSheetReading
    {
        $message = $this->ask(
            $image,
            $mediaType,
            GroupSheetPrompt::SYSTEM,
            GroupSheetPrompt::context($context),
            GroupSheetPrompt::schema(),
        );

        return GroupSheetReadingParser::parse(
            self::answer($message),
            $message->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
        );
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @throws ScoresheetUnreadable
     */
    private function ask(string $image, string $mediaType, string $system, string $context, array $schema): BetaMessage
    {
        if (!$this->isAvailable()) {
            throw new ScoresheetUnreadable('No Anthropic API key configured.');
        }

        $type = MediaType::tryFrom($mediaType) ?? throw new ScoresheetUnreadable(sprintf(
            'Unsupported image type "%s".',
            $mediaType,
        ));

        try {
            return $this
                ->client()
                ->beta->messages->create(
                    maxTokens: 16_000,
                    messages: [[
                        'role' => 'user',
                        'content' => [
                            BetaImageBlockParam::with(source: BetaBase64ImageSource::with(
                                base64_encode($image),
                                $type,
                            )),
                            ['type' => 'text', 'text' => $context],
                        ],
                    ]],
                    model: self::MODEL,
                    fallbacks: 'default',
                    outputConfig: [
                        'effort' => self::EFFORT,
                        'format' => ['type' => 'json_schema', 'schema' => $schema],
                    ],
                    system: $system,
                    betas: [self::FALLBACK_BETA],
                    requestOptions: ['timeout' => 120.0, 'maxRetries' => 1],
                );
        } catch (AnthropicException $exception) {
            throw new ScoresheetUnreadable(
                'The Claude API request failed: ' . $exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * @return array<array-key, mixed> the decoded JSON answer
     *
     * @throws ScoresheetUnreadable
     */
    private static function answer(BetaMessage $message): array
    {
        if ('end_turn' !== $message->stopReason) {
            throw new ScoresheetUnreadable(sprintf('Claude stopped with "%s".', $message->stopReason ?? 'unknown'));
        }

        foreach ($message->content as $block) {
            if (!$block instanceof BetaTextBlock) {
                continue;
            }

            try {
                // The decoded answer is untyped by nature; it is checked right below and parsed defensively.
                // @mago-expect analysis:mixed-assignment
                $data = json_decode($block->text, associative: true, flags: JSON_THROW_ON_ERROR);
            } catch (\JsonException $exception) {
                throw new ScoresheetUnreadable('Claude did not return valid JSON.', previous: $exception);
            }

            if (!is_array($data)) {
                throw new ScoresheetUnreadable('Claude did not return a JSON object.');
            }

            return $data;
        }

        throw new ScoresheetUnreadable('Claude returned no text.');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: $this->apiKey);
    }
}
