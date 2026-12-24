<?php

declare(strict_types=1);

namespace EugeneErg\DialogsTelegram\Tests\Support\Check;

use EugeneErg\Dialogs\Contracts\ResultInterface;
use EugeneErg\Dialogs\Contracts\RouterInterface;
use EugeneErg\Dialogs\Incoming;
use EugeneErg\Dialogs\Routing\Open;

final readonly class CheckRouter implements RouterInterface
{
    public function command(Incoming $message): Open|null
    {
        return $message->text() === '/check' ? new Open(new CheckStart()) : null;
    }

    public function reply(ResultInterface $about, Incoming $message): Open|null
    {
        return null;
    }

    public function other(Incoming $message): Open|null
    {
        return null;
    }
}
