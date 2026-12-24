<?php

declare(strict_types=1);

use EugeneErg\DialogsTelegram\Tests\Support\Check\CheckBot;
use EugeneErg\TelegramBotApiClient\Domain\Shared\Duration;
use EugeneErg\TelegramBotApiClient\Exception\RetryableExceptionInterface;
use EugeneErg\TelegramBotApiClient\Telegram;
use Psr\Clock\ClockInterface;

require __DIR__ . '/../vendor/autoload.php';

$token = getenv('TELEGRAM_BOT_TOKEN');

if ($token === false || $token === '') {
    fwrite(STDERR, "Set TELEGRAM_BOT_TOKEN: @BotFather gives it.\n");

    exit(1);
}

$telegram = Telegram::create($token);
$username = $telegram->bot()->me()->username->value ?? '';
$bot = new CheckBot($telegram, new class() implements ClockInterface {
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }
}, $username);
echo 'Open ', $bot->invite(), "\nor write /check to @", $username, ". Ctrl+C stops it.\n";
$polling = $telegram->longPolling(Duration::seconds(5));

while (connection_status() === CONNECTION_NORMAL) {
    try {
        foreach ($polling->poll() as $update) {
            [$outcome, $problems] = $bot->handle($update);
            echo date('H:i:s '), $outcome === null ? 'not for dialogs' : $outcome->status->name;
            echo $outcome?->step === null ? '' : ' ' . $outcome->step::class, "\n";
            array_map(static fn (string $problem) => print ("  ! {$problem}\n"), $problems);
        }
    } catch (RetryableExceptionInterface $exception) {
        echo '  ! ', $exception->getMessage(), "\n";
        sleep(3);
    }

    array_map(static fn (string $problem) => print ("  ! {$problem}\n"), $bot->tick());
}
