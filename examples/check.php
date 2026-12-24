<?php

declare(strict_types=1);

use EugeneErg\DialogsTelegram\Tests\Support\Check\CheckBot;
use EugeneErg\DialogsTelegram\Tests\Support\Check\Checked;
use EugeneErg\TelegramBotApiClient\Domain\Shared\Duration;
use EugeneErg\TelegramBotApiClient\Exception\RetryableExceptionInterface;
use EugeneErg\TelegramBotApiClient\Telegram;
use Psr\Clock\ClockInterface;

require __DIR__ . '/../vendor/autoload.php';

// A live check: run it, write /check to the bot and answer six questions.
// Use a bot made for tests: messages that wait for it will be read. It keeps nothing: stop it, and it forgets all.
// With --once it stops when the check is over, and fails if anything was wrong: for GitHub Actions, see live.yml.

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
$isOnce = getopt('', ['once']) === ['once' => false];
$checked = null;
$wrong = [];

$tell = static function (string ...$problems) use (&$wrong): void {
    foreach ($problems as $problem) {
        $wrong[] = $problem;
        echo '  ! ', $problem, "\n";
    }
};

while (!$isOnce || $checked === null) {
    try {
        foreach ($polling->poll() as $update) {
            [$outcome, $problems] = $bot->handle($update);
            echo date('H:i:s '), $outcome === null ? 'not for dialogs' : $outcome->status->name;
            echo $outcome?->step === null ? '' : ' ' . $outcome->step::class, "\n";
            $tell(...$problems);

            if ($outcome?->result instanceof Checked) {
                $checked = $outcome->result;
                echo $checked->message()->plain(), "\n";
            }
        }
    } catch (RetryableExceptionInterface $exception) {
        echo '  ! ', $exception->getMessage(), "\n";
        sleep(3);
    }

    $tell(...$bot->tick());
}

exit($checked->wrong === [] && $wrong === [] ? 0 : 1);
