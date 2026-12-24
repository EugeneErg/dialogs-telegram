<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Message;

/**
 * The button that shares the phone is given to the channel.
 */
#[Step('check.phone')]
final readonly class AskPhone implements StepInterface
{
    public const string NAME = 'check.phone';

    /**
     * @param list<string> $wrong
     */
    public function __construct(public array $wrong)
    {
    }

    public function message(): Message
    {
        return Message::text('4. Share your phone by the button below, or write "no". It is not kept anywhere.');
    }
}
