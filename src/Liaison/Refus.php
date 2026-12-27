<?php

declare(strict_types=1);

namespace App\Liaison;

/** axishumain.fr n'a pas fait ce qu'on lui demandait. */
final class Refus extends \RuntimeException
{
    public function __construct(string $message, public readonly int $statut = 0, ?\Throwable $avant = null)
    {
        parent::__construct($message, $statut, $avant);
    }

    /** Refaire la même demande plus tard n'y changerait rien. */
    public function definitif(): bool
    {
        return \in_array($this->statut, [400, 409, 413, 422], true);
    }
}
