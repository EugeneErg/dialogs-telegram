<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * Two messages of Telegram.
 */
#[Step('check.long')]
final readonly class AskLong implements StepInterface
{
    /**
     * @param list<string> $wrong
     */
    public function __construct(public array $wrong)
    {
    }

    public function message(): Message
    {
        return Message::text('6. A long text, in two messages:')
            ->paragraph(rtrim(str_repeat('The quick brown fox jumps over the lazy dog. ', 100)))
            ->paragraph('The buttons are only under the second.')
            ->choices(...Verdict::cases());
    }
}
