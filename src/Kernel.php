<?php

declare(strict_types=1);

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        // Tout est rangé en UTC ; Twig affiche à l'heure de Paris (config/packages/twig.yaml).
        date_default_timezone_set('UTC');
        parent::boot();
    }
}
