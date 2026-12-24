<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use EugeneErg\Dialogs\Contracts\ReceiverInterface;
use EugeneErg\Dialogs\Exceptions\ForgedRequestException;
use EugeneErg\TelegramBotApiClient\Application\Update\WebhookRequestParser;
use EugeneErg\TelegramBotApiClient\Domain\Update\Webhook\WebhookSecret;
use EugeneErg\TelegramBotApiClient\Exception\InvalidWebhookRequestException;
use EugeneErg\TelegramBotApiClient\Telegram;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Reads the webhook. The secret is the one given to Bot::setWebhook(): without it anybody could speak for anybody, so it
 * cannot be left out.
 */
final readonly class TelegramReceiver implements ReceiverInterface
{
    private WebhookRequestParser $parser;

    public function __construct(
        Telegram $telegram,
        WebhookSecret $secret,
        private UpdateReader $reader,
    ) {
        $this->parser = $telegram->webhookParser($secret);
    }

    public function read(ServerRequestInterface $request): array
    {
        try {
            $update = $this->parser->parse(
                (string) $request->getBody(),
                $request->getHeaderLine(WebhookRequestParser::SECRET_TOKEN_HEADER),
            );
        } catch (InvalidWebhookRequestException $exception) {
            throw new ForgedRequestException($exception->getMessage(), previous: $exception);
        }

        $message = $this->reader->read($update);

        return $message === null ? [] : [$message];
    }
}
