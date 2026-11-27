<?php

declare(strict_types=1);

namespace ITHilbert\DevTools;

use Closure;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use Throwable;

/**
 * Ruft am Ende der Testausführung den übergebenen Callback auf (#2286).
 */
final readonly class AusfuehrungBeendetSubscriber implements ExecutionFinishedSubscriber
{
    /**
     * @param  Closure(): void  $beiEnde
     */
    public function __construct(private Closure $beiEnde) {}

    public function notify(ExecutionFinished $event): void
    {
        try {
            ($this->beiEnde)();
        } catch (Throwable $fehler) {
            PhpunitProblemeAusgabe::fehlerMelden($fehler);
        }
    }
}
