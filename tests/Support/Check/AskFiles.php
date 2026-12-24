<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Attributes\Step;
use EugeneErg\Dialogs\Contracts\StepInterface;
use EugeneErg\Dialogs\Message\Attachment;
use EugeneErg\Dialogs\Message\Message;

#[Step('check.files')]
final readonly class AskFiles implements StepInterface
{
    /**
     * @param list<string> $wrong
     */
    public function __construct(public array $wrong)
    {
    }

    public function message(): Message
    {
        return Message::text('3. It is under a picture, and "✓ Seven" is written above. Send an album of three photos: I will ask the next question once.')
            ->attach(Attachment::image('https://telegram.org/img/t_logo.png'));
    }
}
