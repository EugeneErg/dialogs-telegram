<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests;

use EugeneErg\Dialogs\Channel\Button;
use EugeneErg\Dialogs\Channel\Later;
use EugeneErg\Dialogs\Channel\Outgoing;
use EugeneErg\Dialogs\Channel\Reason;
use EugeneErg\Dialogs\Channel\Rejected;
use EugeneErg\Dialogs\Channel\Sent;
use EugeneErg\Dialogs\Chat;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\AttachmentKind;
use EugeneErg\Dialogs\Message\Span;
use EugeneErg\DialogsTelegram\InvitationLink;
use EugeneErg\DialogsTelegram\TelegramChannel;
use EugeneErg\DialogsTelegram\Tests\Support\MovingClock;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\Reply\RemoveKeyboard;
use EugeneErg\TelegramBotApiClient\Domain\Keyboard\ReplyMarkup;
use EugeneErg\TelegramBotApiClient\Exception\ApiException;
use EugeneErg\TelegramBotApiClient\Testing\FakeTelegram;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class TelegramChannelTest extends TestCase
{
    private FakeTelegram $telegram;

    private MovingClock $clock;

    protected function setUp(): void
    {
        $this->telegram = new FakeTelegram();
        $this->clock = new MovingClock();
    }

    #[Test]
    public function aTextWithALook(): void
    {
        $this->telegram->willReturn('sendMessage', ['message_id' => 17]);
        $result = $this->send(new Outgoing('step', [
            new Span('😀 '),
            Span::bold('<b>Ann</b>'),
            new Span(''),
            Span::italic(' hi '),
            Span::code('x'),
            Span::link('site', 'https://a.b/c'),
        ], replyTo: '16'), '-5/7');

        $this->assertEquals(new Sent('17'), $result);
        $this->assertSame([
            'chat_id' => -5,
            'message_thread_id' => 7,
            'text' => '😀 <b>Ann</b> hi xsite',
            'entities' => [
                ['type' => 'bold', 'offset' => 3, 'length' => 10],
                ['type' => 'italic', 'offset' => 13, 'length' => 4],
                ['type' => 'code', 'offset' => 17, 'length' => 1],
                ['type' => 'text_link', 'offset' => 18, 'length' => 4, 'url' => 'https://a.b/c'],
            ],
            'link_preview_options' => ['is_disabled' => true],
            'reply_parameters' => ['message_id' => 16, 'allow_sending_without_reply' => true],
        ], $this->sorted('sendMessage'));
    }

    /**
     * @param list<string> $labels
     * @param list<int> $rows
     */
    #[Test]
    #[DataProvider('provideButtonsCases')]
    public function buttons(array $labels, array $rows): void
    {
        $buttons = array_map(static fn (string $label): Button => new Button($label, 'm:' . $label), $labels);
        $this->send(new Outgoing('step', [new Span('?')], buttons: [...$buttons, new Button('Terms', url: 'https://a.b/c')]));
        $keyboard = $this->telegram->lastCall('sendMessage')->parameter('reply_markup');
        $this->assertIsArray($keyboard);
        $this->assertIsArray($keyboard['inline_keyboard']);
        $seen = [];

        foreach ($keyboard['inline_keyboard'] as $row) {
            $this->assertIsArray($row);
            $seen[] = array_column($row, 'text');
        }

        $this->assertSame([...$rows, 1], array_map(count(...), $seen));
        $this->assertSame([...$labels, 'Terms'], array_merge(...$seen), 'the order is that of the numbers');
    }

    /**
     * @return iterable<string, array{list<string>, list<int>}>
     */
    public static function provideButtonsCases(): iterable
    {
        yield 'yes or no' => [['Yes, it is me', 'No'], [2]];

        yield 'sizes' => [['30 cm', '40 cm', '50 cm', '60 cm', '70 cm'], [4, 1]];

        yield 'digits' => [['1', '2', '3', '4', '5'], [4, 1]];

        yield 'long ones' => [['No, I have changed my mind', 'Yes'], [1, 1]];

        yield 'wide letters' => [['はい、お願いします', 'いいえ'], [1, 1]];
    }

    #[Test]
    public function files(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'dialogs');
        file_put_contents($path, 'hello');

        try {
            $this->send(new Outgoing('step', [new Span('Look')], Attachment::image('https://a.b/1.jpg')));
            $this->send(new Outgoing('step', [], new Attachment(AttachmentKind::Video, 'AgACAgIAAx-_1')));
            $this->send(new Outgoing('step', [], new Attachment(AttachmentKind::Audio, 'AgACAgIAAx-_2')));
            $this->send(new Outgoing('step', [], Attachment::document($path, 'bill.txt')));
        } finally {
            unlink($path);
        }

        $photo = $this->telegram->lastCall('sendPhoto');
        $this->assertSame(['https://a.b/1.jpg', 'Look'], [$photo->parameter('photo'), $photo->parameter('caption')]);
        $this->assertSame('AgACAgIAAx-_1', $this->telegram->lastCall('sendVideo')->parameter('video'));
        $this->assertNull($this->telegram->lastCall('sendVideo')->parameters['caption'] ?? null);
        $this->assertSame('AgACAgIAAx-_2', $this->telegram->lastCall('sendAudio')->parameter('audio'));
        $upload = $this->telegram->lastCall('sendDocument')->upload('document');
        $this->assertSame(['bill.txt', 'hello'], [$upload->filename, $upload->contents]);
    }

    #[Test]
    public function aMissingFileIsNotTriedAgain(): void
    {
        $result = $this->send(new Outgoing('step', [], Attachment::image('/no/such.jpg')));

        $this->assertInstanceOf(Rejected::class, $result);
        $this->assertSame(Reason::Invalid, $result->reason);
        $this->assertSame([], $this->telegram->calls());
    }

    #[Test]
    public function aKeyboardOfTheApplication(): void
    {
        $channel = new TelegramChannel(
            $this->telegram->telegram()->bot(),
            $this->clock,
            static fn (string $name, Chat $chat): ReplyMarkup|null => $name === 'phone' . $chat->address ? new RemoveKeyboard() : null,
        );
        $chat = new Chat('telegram', '42');
        $channel->send($chat, new Outgoing('phone42', [new Span('?')]));
        $channel->send($chat, new Outgoing('other', [new Span('?')]));
        $channel->send($chat, new Outgoing('phone42', [new Span('?')], buttons: [new Button('Yes', 'm')]));
        $markups = array_map(static fn ($call): mixed => $call->parameters['reply_markup'] ?? null, $this->telegram->calls());

        $this->assertSame(['remove_keyboard' => true], $markups[0]);
        $this->assertNull($markups[1]);
        $this->assertSame(['inline_keyboard' => [[['text' => 'Yes', 'callback_data' => 'm']]]], $markups[2]);
    }

    #[Test]
    public function anAnsweredQuestion(): void
    {
        $chat = new Chat('telegram', '-5/7');
        $this->assertEquals(new Sent('17'), $this->channel()->edit($chat, '17', new Outgoing('step', [
            Span::bold('Size?'),
            new Span("\n\n✓ 40 cm"),
        ])));
        $this->channel()->edit($chat, '18', new Outgoing('step', [new Span('Look')], Attachment::image('/gone.jpg')));

        $text = $this->telegram->lastCall('editMessageText');
        $this->assertSame([-5, 17, "Size?\n\n✓ 40 cm"], [$text->parameter('chat_id'), $text->parameter('message_id'), $text->parameter('text')]);
        $this->assertArrayNotHasKey('reply_markup', $text->parameters);
        $this->assertSame([['type' => 'bold', 'offset' => 0, 'length' => 5]], $text->parameter('entities'));
        $this->assertSame('Look', $this->telegram->lastCall('editMessageCaption')->parameter('caption'));
    }

    #[Test]
    public function anEditThatWasDone(): void
    {
        $this->telegram->willFail('editMessageText', 400, 'Bad Request: message is not modified: specified new message content…');
        $this->telegram->willFail('editMessageText', 400, 'Bad Request: message to edit not found');
        $edit = fn (): object => $this->channel()->edit(new Chat('telegram', '42'), '17', new Outgoing('step', [new Span('?')]));

        $this->assertEquals(new Sent('17'), $edit());
        $this->assertInstanceOf(Rejected::class, $edit());
    }

    #[Test]
    #[DataProvider('provideRefusalsCases')]
    public function refusals(int $code, string $description, Reason $reason): void
    {
        $this->telegram->willFail('sendMessage', $code, $description);
        $result = $this->send(new Outgoing('step', [new Span('?')]));

        $this->assertInstanceOf(Rejected::class, $result);
        $this->assertSame($reason, $result->reason);
        $this->assertStringContainsString($description, $result->details);
    }

    /**
     * @return iterable<string, array{int, string, Reason}>
     */
    public static function provideRefusalsCases(): iterable
    {
        yield 'blocked' => [403, 'Forbidden: bot was blocked by the user', Reason::Blocked];

        yield 'no chat' => [400, 'Bad Request: chat not found', Reason::Blocked];

        yield 'no peer' => [400, 'Bad Request: PEER_ID_INVALID', Reason::Blocked];

        yield 'a wrong message' => [400, 'Bad Request: message is too long', Reason::Invalid];
    }

    #[Test]
    public function telegramAsksToWait(): void
    {
        $this->telegram->willFail('sendMessage', 429, 'Too Many Requests: retry after 30', 30);

        $this->assertEquals(
            new Later($this->clock->now()->modify('+30 seconds')),
            $this->send(new Outgoing('step', [new Span('?')])),
        );
    }

    /**
     * It may still come: a failure of theirs, or a token that somebody will put right.
     */
    #[Test]
    #[DataProvider('provideFailuresCases')]
    public function failures(int $code): void
    {
        $this->telegram->willFail('sendMessage', $code, 'Oops');

        $this->expectException(ApiException::class);
        $this->send(new Outgoing('step', [new Span('?')]));
    }

    /**
     * @return iterable<int, array{int}>
     */
    public static function provideFailuresCases(): iterable
    {
        yield [401];

        yield [404];

        yield [500];

        yield [502];
    }

    #[Test]
    public function aPressIsAcknowledged(): void
    {
        $chat = new Chat('telegram', '42');
        $this->channel()->acknowledge($chat, 'press 900');
        $this->channel()->acknowledge($chat, '17');

        $this->assertCount(1, $this->telegram->calls());
        $this->assertSame('900', $this->telegram->lastCall('answerCallbackQuery')->parameter('callback_query_id'));
    }

    #[Test]
    public function aLinkToTheBot(): void
    {
        $this->assertSame('https://t.me/my_bot?start=c0de', (new InvitationLink('@my_bot'))->to('c0de'));
    }

    private function channel(): TelegramChannel
    {
        return new TelegramChannel($this->telegram->telegram()->bot(), $this->clock);
    }

    private function send(Outgoing $message, string $address = '42'): Later|Rejected|Sent
    {
        return $this->channel()->send(new Chat('telegram', $address), $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function sorted(string $method): array
    {
        $parameters = $this->telegram->lastCall($method)->parameters;
        $order = ['chat_id', 'message_thread_id', 'text', 'entities', 'link_preview_options', 'reply_parameters'];
        uksort($parameters, static fn (string $a, string $b): int => array_search($a, $order, true) <=> array_search($b, $order, true));

        return $parameters;
    }
}
