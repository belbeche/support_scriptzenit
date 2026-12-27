<?php

declare(strict_types=1);

namespace App\Controller\Console;

use App\Entity\Agent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

#[Route('/console')]
final class AccesController extends AbstractController
{
    #[Route('/connexion', name: 'console_connexion', methods: ['GET', 'POST'])]
    public function connexion(AuthenticationUtils $a): Response
    {
        if ($this->getUser()) {
            return $this->redirectToRoute('console');
        }
        $erreur = $a->getLastAuthenticationError();

        return $this->render('console/connexion.html.twig', ['dernier' => $a->getLastUsername(), 'erreur' => $erreur], new Response('', $erreur ? 422 : 200));
    }

    #[Route('/compte', name: 'console_compte', methods: ['GET', 'POST'])]
    public function compte(Request $r, #[CurrentUser] Agent $agent, UserPasswordHasherInterface $hacheur, EntityManagerInterface $em): Response
    {
        $form = $this->createFormBuilder()
            ->add('actuel', PasswordType::class, ['label' => 'Mot de passe actuel', 'attr' => ['autocomplete' => 'current-password'], 'constraints' => [new UserPassword(message: 'Ce n’est pas votre mot de passe actuel.')]])
            ->add('nouveau', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les deux saisies sont différentes.',
                'first_options' => ['label' => 'Nouveau mot de passe', 'help' => '12 caractères au moins. Une phrase fait très bien l’affaire.'],
                'second_options' => ['label' => 'Le même, une seconde fois'],
                'options' => ['attr' => ['autocomplete' => 'new-password']],
                'constraints' => [new NotBlank(), new Length(min: 12, max: 200)],
            ])->getForm()->handleRequest($r);
        if ($form->isSubmitted() && $form->isValid()) {
            $agent->setMotDePasse($hacheur->hashPassword($agent, $form->get('nouveau')->getData()));
            $em->flush();
            $this->addFlash('ok', 'Mot de passe changé.');

            return $this->redirectToRoute('console_compte');
        }

        return $this->render('console/compte.html.twig', ['form' => $form]);
    }
}
