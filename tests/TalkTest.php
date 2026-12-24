<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests;

use EugeneErg\Dialogs\Channel\Limits;
use EugeneErg\Dialogs\Input\Contact;
use EugeneErg\Dialogs\Input\File;
use EugeneErg\Dialogs\Input\Files;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\Dialogs\OutcomeStatus;
use EugeneErg\Dialogs\Testing\Explorer;
use EugeneErg\DialogsTelegram\TelegramChannel;
use EugeneErg\DialogsTelegram\Tests\Support\Check\AskFiles;
use EugeneErg\DialogsTelegram\Tests\Support\Check\AskPhone;
use EugeneErg\DialogsTelegram\Tests\Support\Check\CheckBot;
use EugeneErg\DialogsTelegram\Tests\Support\Check\Checked;
use EugeneErg\DialogsTelegram\Tests\Support\Check\CheckScenario;
use EugeneErg\DialogsTelegram\Tests\Support\Check\CheckStart;
use EugeneErg\DialogsTelegram\Tests\Support\MovingClock;
use EugeneErg\TelegramBotApiClient\Testing\FakeCall;
use EugeneErg\TelegramBotApiClient\Testing\FakeTelegram;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_slice;
use function count;

/**
 * Everything together: updates of Telegram come, calls of its API go.
 *
 * @internal
 */
final class TalkTest extends TestCase
{
    private const array ANN = ['id' => 42, 'is_bot' => false, 'first_name' => 'Ann'];

    private const array CHAT = ['id' => 42, 'type' => 'private', 'first_name' => 'Ann'];

    private FakeTelegram $telegram;

    private MovingClock $clock;

    private CheckBot $bot;

    private int $ids = 500;

    /**
     * @var int how many calls have been looked at
     */
    private int $seen = 0;

    protected function setUp(): void
    {
        $this->telegram = new FakeTelegram();
        $this->clock = new MovingClock();
        $this->bot = new CheckBot($this->telegram->telegram(), $this->clock, 'my_bot');
    }

    #[Test]
    public function theWholeWay(): void
    {
        $this->assertSame(1, preg_match('~^https://t\\.me/my_bot\\?start=(.+)$~', $this->bot->invite(), $match));
        $this->message(['text' => '/start ' . ($match[1] ?? ''), 'entities' => [['type' => 'bot_command', 'offset' => 0, 'length' => 6]]]);
        $this->assertSame(['sendMessage'], $this->methods());

        // the old button is acknowledged first, then the next question goes, and the buttons are taken away
        $look = $this->telegram->lastCall('sendMessage');
        $this->press($look, 0);
        $this->assertSame(['answerCallbackQuery', 'sendMessage', 'editMessageText'], $this->methods());

        $this->message(['text' => '7']);
        $this->assertSame(['sendPhoto', 'editMessageText'], $this->methods());
        $text = $this->telegram->lastCall('editMessageText')->parameter('text');
        $this->assertIsString($text);
        $this->assertStringEndsWith("\n\n✓ Seven", $text);

        foreach ([1, 2, 3] as $number) {
            $this->message(['media_group_id' => 'A', 'photo' => [
                ['file_id' => 'F' . $number, 'file_unique_id' => 'U' . $number, 'width' => 1, 'height' => 1],
            ]]);
        }

        $this->assertSame(['sendMessage'], $this->methods(), 'the album is one answer');
        $this->assertSame(
            [[['text' => 'Share my phone', 'request_contact' => true]]],
            $this->markup($this->telegram->lastCall('sendMessage'))['keyboard'] ?? null,
        );

        $this->message(['contact' => ['phone_number' => '+1', 'first_name' => 'Bob', 'user_id' => 43]]);
        $this->message(['contact' => ['phone_number' => '+2', 'first_name' => 'Ann', 'user_id' => 42]]);
        $this->assertSame(['sendMessage', 'sendMessage'], $this->methods());
        $silence = $this->telegram->lastCall('sendMessage');
        $this->assertSame(['remove_keyboard' => true], $this->markup($silence));
        $this->assertSame(['message_id' => $this->ids, 'allow_sending_without_reply' => true], $silence->parameter('reply_parameters'));

        $this->clock->move('+1 minute');
        $this->assertSame([], $this->bot->tick());
        $this->assertSame(['sendMessage', 'sendMessage'], $this->methods(), 'the long text goes in two');
        $this->assertSame([], $this->markup($this->telegram->calls('sendMessage')[count($this->telegram->calls('sendMessage')) - 2]));

        $outcome = $this->press($this->telegram->lastCall('sendMessage'), 0);
        $this->assertSame(['answerCallbackQuery', 'sendMessage', 'editMessageText'], $this->methods());
        $this->assertSame(OutcomeStatus::Finished, $outcome);
        $this->assertSame('All is right.', $this->telegram->lastCall('sendMessage')->parameter('text'));

        // the first question is long gone
        $this->press($look, 1);
        $this->assertSame(['answerCallbackQuery'], $this->methods());
    }

    #[Test]
    public function theScenarioItself(): void
    {
        $limits = (new TelegramChannel($this->telegram->telegram()->bot(), $this->clock))->limits();
        $found = Explorer::of(new CheckScenario())
            ->answers(AskFiles::class, new Files([new File(AttachmentKind::Image, '1')]))
            ->answers(AskPhone::class, new Contact('+1'), new Contact('+1', person: '1'), 'no')
            ->channel('telegram', $limits)
            ->channel('whatsapp', new Limits(buttons: 3, label: 20))
            ->explore(new CheckStart());

        $this->assertSame([], $found->problems());
        $this->assertSame(['telegram: "check.long" goes in 2 messages'], array_values(array_filter(
            $found->changes,
            static fn (string $change): bool => str_starts_with($change, 'telegram'),
        )));
        $this->assertNotSame([], $found->messages['check.done'] ?? []);
        $this->assertStringContainsString('wrong', (new Checked(['the look']))->message()->plain());
    }

    /**
     * @return list<string> what has been called since the last time
     */
    private function methods(): array
    {
        $calls = array_slice($this->telegram->calls(), $this->seen);
        $this->seen += count($calls);

        return array_map(static fn (FakeCall $call): string => $call->method, $calls);
    }

    /**
     * @return array<mixed>
     */
    private function markup(FakeCall $call): array
    {
        $markup = $call->parameters['reply_markup'] ?? [];

        return \is_array($markup) ? $markup : [];
    }

    /**
     * @param array<string, mixed> $message
     */
    private function message(array $message): void
    {
        [, $problems] = $this->bot->handle($this->telegram->update(['message' => $message + [
            'message_id' => ++$this->ids,
            'date' => $this->clock->now()->getTimestamp(),
            'from' => self::ANN,
            'chat' => self::CHAT,
        ]]));

        $this->assertSame([], $problems);
    }

    private function press(FakeCall $question, int $button): OutcomeStatus|null
    {
        $rows = $this->markup($question)['inline_keyboard'] ?? null;
        $this->assertIsArray($rows);
        $buttons = array_merge(...array_filter($rows, is_array(...)));
        $pressed = $buttons[$button] ?? null;
        $this->assertIsArray($pressed);
        [$outcome, $problems] = $this->bot->handle($this->telegram->update(['callback_query' => [
            'id' => (string) ++$this->ids,
            'from' => self::ANN,
            'chat_instance' => 'x',
            'data' => $pressed['callback_data'] ?? null,
            'message' => ['message_id' => 1, 'date' => 1, 'text' => '?', 'chat' => self::CHAT],
        ]]));

        $this->assertSame([], $problems);

        return $outcome?->status;
    }
}
