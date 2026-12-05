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
 * refusal fallback lets another model answer if Claude Opus 5.5 declines.
 */
final class ClaudeScoresheetReader implements ScoresheetReader
{
    public const string MODEL = 'claude-opus-5-5';

    /** USD per million tokens of {@see MODEL} (input, output) – for cost estimates only. */
    public const array PRICE_PER_MILLION = [4.0, 20.0];

    public static function estimatedCost(int $inputTokens, int $outputTokens): float
    {
        return (($inputTokens * self::PRICE_PER_MILLION[0]) + ($outputTokens * self::PRICE_PER_MILLION[1])) / 1_000_000;
    }

    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Reading handwriting and checking the totals benefits from thinking; tuned with the evaluation set. */
    private const string EFFORT = 'high';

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
        if (!$this->isAvailable()) {
            throw new ScoresheetUnreadable('No Anthropic API key configured.');
        }

        $type = MediaType::tryFrom($mediaType) ?? throw new ScoresheetUnreadable(sprintf(
            'Unsupported image type "%s".',
            $mediaType,
        ));

        try {
            $message = $this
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
                            ['type' => 'text', 'text' => ScoresheetPrompt::context($context)],
                        ],
                    ]],
                    model: self::MODEL,
                    fallbacks: 'default',
                    outputConfig: [
                        'effort' => self::EFFORT,
                        'format' => ['type' => 'json_schema', 'schema' => ScoresheetPrompt::schema()],
                    ],
                    system: ScoresheetPrompt::SYSTEM,
                    betas: [self::FALLBACK_BETA],
                    requestOptions: ['timeout' => 120.0, 'maxRetries' => 1],
                );
        } catch (AnthropicException $exception) {
            throw new ScoresheetUnreadable(
                'The Claude API request failed: ' . $exception->getMessage(),
                previous: $exception,
            );
        }

        return self::reading($message);
    }

    private static function reading(BetaMessage $message): ScoresheetReading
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

            return ScoresheetReadingParser::parse(
                $data,
                $message->model,
                $message->usage->inputTokens,
                $message->usage->outputTokens,
            );
        }

        throw new ScoresheetUnreadable('Claude returned no text.');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: $this->apiKey);
    }
}
