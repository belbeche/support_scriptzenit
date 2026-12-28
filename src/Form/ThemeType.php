<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Theme;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ThemeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $options): void
    {
        $b->add('titre', TextType::class, ['label' => 'Nom du thème', 'empty_data' => ''])
            ->add('resume', TextType::class, ['label' => 'En une phrase', 'empty_data' => '', 'required' => false, 'help' => 'Ce qu’on y trouve. Affiché sous le nom.'])
            ->add('produit', CheckboxType::class, ['label' => 'C’est un outil d’AxisHumain', 'required' => false])
            ->add('lien', UrlType::class, ['label' => 'Adresse de l’outil', 'required' => false, 'default_protocol' => 'https', 'help' => 'Le bouton « Ouvrir » de la rubrique y mène.'])
            ->add('slug', TextType::class, ['label' => 'Adresse', 'empty_data' => '', 'required' => false, 'help' => 'Laissez vide : elle se fabrique d’après le nom.'])
            ->add('rang', IntegerType::class, ['label' => 'Place sur la page d’accueil', 'empty_data' => '0', 'help' => 'Le plus petit nombre passe en premier.'])
            ->addEventListener(FormEvents::PRE_SUBMIT, SlugAuto::completer(...));
    }

    public function configureOptions(OptionsResolver $r): void
    {
        $r->setDefaults(['data_class' => Theme::class]);
    }
}
