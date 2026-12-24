<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use DateInterval;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Engine;
use EugeneErg\Dialogs\Outbox;
use EugeneErg\Dialogs\Outcome;
use EugeneErg\Dialogs\Scenarios;
use EugeneErg\DialogsTelegram\InvitationLink;
use EugeneErg\DialogsTelegram\TelegramChannel;
use EugeneErg\DialogsTelegram\Tests\Support\MemoryStorage;
use EugeneErg\DialogsTelegram\UpdateReader;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Reply\RemoveKeyboard;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Reply\ReplyKeyboard;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Reply\RequestContactButton;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\ReplyMarkup;
use EugeneErg\TelegramBotApiClient\Domain\Update\Update;
use EugeneErg\TelegramBotApiClient\Telegram;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * An application in one class.
 */
final readonly class CheckBot
{
    private Engine $engine;

    private Outbox $outbox;

    private UpdateReader $reader;

    public function __construct(
        Telegram $telegram,
        ClockInterface $clock,
        private string $username,
    ) {
        $storage = new MemoryStorage();
        $this->reader = new UpdateReader($clock, $username);
        $this->engine = new Engine(new Scenarios([CheckScenario::class]), $storage, $clock, new CheckRouter());
        $channel = new TelegramChannel($telegram->bot(), $clock, static fn (string $name, Chat $chat): ReplyMarkup|null => match ($name) {
            AskPhone::NAME => new ReplyKeyboard([[new RequestContactButton('Share my phone')]], oneTime: true),
            'check.silence' => new RemoveKeyboard(),
            default => null,
        });
        $this->outbox = new Outbox($this->engine, $storage, ['telegram' => $channel], $clock);
    }

    public function invite(): string
    {
        return (new InvitationLink($this->username))->to($this->engine->invite(new CheckStart(), new DateInterval('PT1H')));
    }

    /**
     * @return array{Outcome|null, list<string>} what has gone wrong
     */
    public function handle(Update $update): array
    {
        $message = $this->reader->read($update);

        if ($message === null) {
            return [null, []];
        }

        $outcome = $this->engine->receive($message);
        $delivery = $this->outbox->answer($message);
        $exceptions = [$outcome->exception, ...$delivery->exceptions];

        return [$outcome, [
            ...array_map(static fn (Throwable $exception): string => $exception->getMessage(), array_values(array_filter($exceptions))),
            ...array_map(static fn (array $pair): string => $pair[0]->name . ': ' . $pair[1]->details, $delivery->rejected),
        ]];
    }

    /**
     * @return list<string> what has gone wrong
     */
    public function tick(): array
    {
        $exceptions = [...$this->engine->tick()->exceptions, ...$this->outbox->deliver()->exceptions];

        return array_map(static fn (Throwable $exception): string => $exception->getMessage(), $exceptions);
    }
}
