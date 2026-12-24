<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram;

use Closure;
use DateInterval;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Channel\Sent;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Contracts\ChannelInterface;
use EugeneErg\TelegramBotApiClient\Application\Bot;
use EugeneErg\TelegramBotApiClient\Domain\Callback\CallbackQueryId;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\ReplyMarkup;
use EugeneErg\TelegramBotApiClient\Domain\Message\ChatMessage;
use EugeneErg\TelegramBotApiClient\Domain\Message\LinkPreviewOptions;
use EugeneErg\TelegramBotApiClient\Domain\Message\MessageId;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\ReplyTo;
use EugeneErg\TelegramBotApiClient\Domain\Message\Outgoing\SendOptions;
use EugeneErg\TelegramBotApiClient\Domain\Text\MessageText;
use EugeneErg\TelegramBotApiClient\Exception\ApiException;
use EugeneErg\TelegramBotApiClient\Exception\BadRequestException;
use EugeneErg\TelegramBotApiClient\Exception\ChatMigratedException;
use EugeneErg\TelegramBotApiClient\Exception\ForbiddenException;
use EugeneErg\TelegramBotApiClient\Exception\TooManyRequestsException;
use InvalidArgumentException;
use Psr\Clock\ClockInterface;

/**
 * Sends the messages of dialogs by a bot. Give the bot no $maxAttempts: Outbox waits and repeats by itself, and does not
 * hold the others.
 */
final readonly class TelegramChannel implements ChannelInterface
{
    /**
     * There is nobody to write to, whatever we say.
     */
    private const array NO_CHAT = ['chat not found', 'peer_id_invalid', 'user not found', 'group chat was deactivated'];

    /**
     * @param (Closure(string, Chat): (ReplyMarkup|null))|null $markup
     *                                                                 by the name of a step or a result: what dialogs know nothing of, a button that shares a phone number or a keyboard
     *                                                                 to be removed. Asked only for messages without buttons of their own: Telegram takes one or the other
     */
    public function __construct(
        private Bot $bot,
        private ClockInterface $clock,
        private Closure|null $markup = null,
    ) {
    }

    /**
     * Telegram names no limit for the text of a button, but a phone shows about so much, and cuts the rest in silence.
     */
    public function limits(): Limits
    {
        return new Limits(text: 4096, caption: 1024, buttons: 100, label: 40);
    }

    public function send(Chat $chat, Outgoing $message): Later|Rejected|Sent
    {
        return $this->attempt(function () use ($chat, $message): Sent {
            $address = Address::parse($chat->address);
            $options = new SendOptions(
                $message->replyTo === null ? null : new ReplyTo(new MessageId((int) $message->replyTo), allowWithoutReply: true),
                threadId: $address->topic,
            );
            $keyboard = Render::keyboard($message->buttons);
            $content = Render::content($message);

            if ($keyboard === null && $this->markup !== null) {
                $keyboard = ($this->markup)($message->name, $chat);
            }

            return new Sent((string) $this->bot->send($content, $address->chat, $keyboard, $options)->id->value);
        });
    }

    public function edit(Chat $chat, string $id, Outgoing $message): Later|Rejected|Sent
    {
        return $this->attempt(function () use ($chat, $id, $message): Sent {
            $target = new ChatMessage(Address::parse($chat->address)->chat, new MessageId((int) $id));
            $keyboard = Render::keyboard($message->buttons);
            $text = Render::text($message->spans);

            try {
                if ($message->attachment !== null) {
                    $this->bot->editCaption($target, $text, $keyboard);
                } else {
                    $this->bot->editText(
                        $target,
                        $text ?? MessageText::plain($message->plain()),
                        $keyboard,
                        LinkPreviewOptions::disabled(),
                    );
                }
            } catch (BadRequestException $exception) {
                // it was done the last time, and we have not heard of it
                if (!str_contains($exception->getDescription(), 'message is not modified')) {
                    throw $exception;
                }
            }

            return new Sent($id);
        });
    }

    public function acknowledge(Chat $chat, string $eventId): void
    {
        $press = UpdateReader::pressOf($eventId);

        if ($press !== null) {
            $this->bot->answerCallbackQuery(new CallbackQueryId($press));
        }
    }

    /**
     * What is not caught may still come: a failure of the network or of Telegram, a wrong token.
     *
     * @param Closure(): Sent $send
     */
    private function attempt(Closure $send): Later|Rejected|Sent
    {
        try {
            return $send();
        } catch (TooManyRequestsException $exception) {
            return new Later($this->clock->now()->add($this->interval($exception)));
        } catch (ChatMigratedException $exception) {
            return new Rejected(Reason::Blocked, $exception->getMessage() . ', it is ' . $exception->getMigrateToChatId()->value);
        } catch (ForbiddenException $exception) {
            return new Rejected(Reason::Blocked, $exception->getMessage());
        } catch (BadRequestException $exception) {
            return new Rejected($this->reasonOf($exception), $exception->getMessage());
        } catch (InvalidArgumentException $exception) {
            // the client knows what Telegram would not take
            return new Rejected(Reason::Invalid, $exception->getMessage());
        }
    }

    private function interval(TooManyRequestsException $exception): DateInterval
    {
        return $exception->getRetryAfter()->toInterval();
    }

    private function reasonOf(ApiException $exception): Reason
    {
        $description = mb_strtolower($exception->getDescription());

        foreach (self::NO_CHAT as $words) {
            if (str_contains($description, $words)) {
                return Reason::Blocked;
            }
        }

        return Reason::Invalid;
    }
}
