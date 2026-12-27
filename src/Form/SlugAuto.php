<?php

declare(strict_types=1);

namespace App\Form;

use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\String\Slugger\AsciiSlugger;

/** Une adresse laissée vide se fabrique toute seule à partir du titre. */
final class SlugAuto
{
    public static function completer(PreSubmitEvent $e): void
    {
        $x = $e->getData();
        if (\is_array($x) && '' === trim((string) ($x['slug'] ?? '')) && \is_string($x['titre'] ?? null)) {
            $x['slug'] = (new AsciiSlugger('fr'))->slug($x['titre'])->lower()->truncate(110)->trimEnd('-')->toString();
            $e->setData($x);
        }
    }
}
