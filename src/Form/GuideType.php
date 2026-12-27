<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Guide;
use App\Entity\Theme;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class GuideType extends AbstractType
{
    public function buildForm(FormBuilderInterface $b, array $options): void
    {
        $b->add('titre', TextType::class, ['label' => 'Titre', 'empty_data' => '', 'help' => 'Avec les mots du client : « Mon site ne fonctionne pas ».'])
            ->add('theme', EntityType::class, ['label' => 'Thème', 'class' => Theme::class, 'choice_label' => 'titre', 'placeholder' => 'Choisir'])
            ->add('resume', TextType::class, ['label' => 'En une phrase', 'empty_data' => '', 'help' => 'Affiché dans la recherche et dans Google.'])
            ->add('contenu', TextareaType::class, ['label' => 'Le guide', 'empty_data' => '', 'attr' => ['rows' => 22], 'help' => '## pour un intertitre, 1. pour une étape, - pour une liste, **gras**, [texte](https://adresse) pour un lien.'])
            ->add('slug', TextType::class, ['label' => 'Adresse de la page', 'empty_data' => '', 'required' => false, 'help' => 'Laissez vide : elle se fabrique d’après le titre. Une fois le guide en ligne, n’y touchez plus.'])
            ->add('rang', IntegerType::class, ['label' => 'Place dans le thème', 'empty_data' => '0', 'help' => 'Le plus petit nombre passe en premier.'])
            ->add('publie', CheckboxType::class, ['label' => 'Visible sur le site', 'required' => false])
            ->addEventListener(FormEvents::PRE_SUBMIT, SlugAuto::completer(...));
    }

    public function configureOptions(OptionsResolver $r): void
    {
        $r->setDefaults(['data_class' => Guide::class]);
    }
}
