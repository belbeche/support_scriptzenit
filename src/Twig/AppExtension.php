<?php

declare(strict_types=1);

namespace App\Twig;

use App\Liaison\Plateforme;
use App\Repository\DossierRepository;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final class AppExtension
{
    private ?GithubFlavoredMarkdownConverter $convertisseur = null;

    public function __construct(private readonly DossierRepository $dossiers, private readonly Plateforme $plateforme)
    {
    }

    /** Le HTML écrit à la main est neutralisé, les liens « javascript: » aussi. */
    #[AsTwigFilter('guide', isSafe: ['html'])]
    public function guide(string $texte): string
    {
        $this->convertisseur ??= new GithubFlavoredMarkdownConverter(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);

        // Une ponctuation française ne passe jamais seule à la ligne.
        $texte = str_replace(['« ', ' »', ' ?', ' !', ' :', ' ;'], ["«\u{A0}", "\u{A0}»", "\u{A0}?", "\u{A0}!", "\u{A0}:", "\u{A0};"], $texte);

        return (string) $this->convertisseur->convert($texte);
    }

    /** « il y a 3 h », « dans 40 min » : en une lecture, on sait si ça presse. */
    #[AsTwigFilter('depuis')]
    public function depuis(?\DateTimeImmutable $d): string
    {
        if (null === $d) {
            return '';
        }
        $s = $d->getTimestamp() - time();
        $m = intdiv(abs($s), 60);
        $x = match (true) {
            $m < 1 => null,
            $m < 60 => $m.' min',
            $m < 2880 => intdiv($m, 60).' h',
            default => intdiv($m, 1440).' jours',
        };

        return null === $x ? 'à l’instant' : ($s < 0 ? 'il y a ' : 'dans ').$x;
    }

    /** Le texte d'un message, avec des liens qu'on peut suivre. Le reste est neutralisé. */
    #[AsTwigFilter('message', isSafe: ['html'])]
    public function message(string $texte): string
    {
        $h = htmlspecialchars($texte, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');

        return nl2br((string) preg_replace('~https://[^\s<>"]+[^\s<>".,;:!?)]~u', '<a href="$0" rel="nofollow noopener">$0</a>', $h));
    }

    #[AsTwigFunction('alertes')]
    public function alertes(): int
    {
        return $this->plateforme->alertes();
    }

    /** @return array<string, int> */
    #[AsTwigFunction('comptes')]
    public function comptes(): array
    {
        return $this->dossiers->compter();
    }
}
