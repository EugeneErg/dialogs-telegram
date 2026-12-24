# dialogs-telegram

[eugene-erg/dialogs](https://github.com/EugeneErg/dialogs) leads the talk,
[eugeneerg/telegram-bot-api-client](https://github.com/EugeneErg/TelegramBotApiClient) speaks to Telegram, and this package
stands between them: it sends the messages of dialogs by a bot and reads its updates.

```shell
composer require eugene-erg/dialogs-telegram nyholm/psr7
```

The client of Telegram needs some implementation of PSR-17 to make its requests. `nyholm/psr7` is one; leave it out if your
project has another, that of Guzzle or Laminas for example.

PHP 8.3 or newer. Until 1.0 a minor version may change what is public.

## A webhook

```php
$telegram = Telegram::create(getenv('TELEGRAM_BOT_TOKEN'));
$receiver = new TelegramReceiver($telegram, new WebhookSecret($secret), new UpdateReader($clock, '@my_bot'));
$channel = new TelegramChannel($telegram->bot(), $clock);

$engine = new Engine($scenarios, $storage, $clock, $router);
$outbox = new Outbox($engine, $storage, ['telegram' => $channel], $clock);

foreach ($receiver->read($request) as $message) {
    $engine->receive($message);
    $outbox->answer($message);
}
```

The secret is the one you give to `Bot::setWebhook()`. A request without it is a `ForgedRequestException`: answer 403.

Without a webhook read the updates yourself: `$reader->read($update)` gives an `Incoming`, or null when nobody speaks to the
bot. Do not forget `$engine->tick()` and `$outbox->deliver()` every minute.

Give `Telegram::create()` no `maxAttempts`: `Outbox` repeats by itself, and while it waits for one chat, it sends to others.

## What a person sends

| In Telegram | In a scenario |
|---|---|
| a text | `string`, `int`, an enum and so on |
| a button under a message | the answer of the button |
| a photo, a video, a voice, a document | `Files`; an album is one answer |
| a contact, a place | `Contact`, `Location` |
| a sticker, a poll, a venue | the class of the client: `Sticker $sticker` |
| `/start CODE` | the dialog prepared by `Engine::invite()` |

A file has only an id: `$telegram->bot()->download(new FileId($file->id))` gets it.

Edited messages, posts of channels, other bots, administrators who hide their names, and those who join a group are left
out.

## What it sends

- Short answers stand side by side, long ones one under another. A label is at most 40 letters, as a phone shows no more:
  with a longer one the answers become a numbered list.
- `Attachment::image($source)` takes a URL, a path (with a slash or a dot in it) or an id of a file Telegram has already.
  Never let a person choose the source.
- A site in the text has no preview.

## A link to the bot

A bot cannot write first. Give a link, and the dialog begins with what you know:

```php
$url = (new InvitationLink('@my_bot'))->to($engine->invite(new OrderStart(5), new DateInterval('PT1H')));
```

## A button that shares a phone

Dialogs know no such button, so say it to the channel by the name of the step:

```php
new TelegramChannel($bot, $clock, fn (string $name, Chat $chat): ?ReplyMarkup => match ($name) {
    'order.phone' => new ReplyKeyboard([[new RequestContactButton('Share my phone')]], oneTime: true),
    'order.address' => new RemoveKeyboard(),
    default => null,
});
```

It is asked only for messages without buttons of their own: Telegram takes one or the other. Compare `Contact::$person` with
`Turn::$person`, or somebody will send the number of another.

## Groups

- Give `UpdateReader` the username of the bot: `/order@my_bot` becomes `/order`, and commands to other bots are left out.
- A bot in the privacy mode hears only commands and replies to it. Ask by buttons, or turn the mode off by @BotFather.
- A topic of a forum is a chat of its own, with an address like `-1001234/17`.
- When a group becomes a supergroup, Telegram gives it another id. Its dialogs are closed as undelivered: begin them again.

## Several bots

A name for each, in the reader and in `Outbox`:

```php
new UpdateReader($clock, '@shop_bot', channel: 'shop');
new Outbox($engine, $storage, ['shop' => $shop, 'support' => $support], $clock);
```

## Checking it on a real bot

```shell
git clone https://github.com/EugeneErg/dialogs-telegram && cd dialogs-telegram && composer install
TELEGRAM_BOT_TOKEN=123:abc php examples/check.php
```

It asks six questions in the bot and says what is wrong. Take a bot made for tests.

Without a computer: put the token into the secret `TELEGRAM_BOT_TOKEN` of a fork, run the workflow "Live check" and write
`/check` to the bot.

`FakeTelegram` of the client stands in for Telegram in tests:
[ours](https://github.com/EugeneErg/dialogs-telegram/blob/main/tests/TalkTest.php) go the whole way through it.
