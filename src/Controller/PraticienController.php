<?php

namespace App\Controller;

use App\Entity\Praticien;
use App\Entity\User;
use App\Form\PraticienType;
use App\Repository\PraticienRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/praticien')]
final class PraticienController extends AbstractController
{
    #[Route(name: 'app_praticien_index', methods: ['GET'])]
    public function index(PraticienRepository $praticienRepository): Response
    {
        return $this->render('praticien/index.html.twig', [
            'praticiens' => $praticienRepository->findAll(),
        ]);
    }

    #[Route('/new', name: 'app_praticien_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $passwordHasher,
        Filesystem $filesystem,
        #[Autowire('%praticiens_directory%')] string $praticiensDirectory,
    ): Response {
        $praticien = new Praticien();
        $form = $this->createForm(PraticienType::class, $praticien, [
            'create_user' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $email = trim((string) $form->get('email')->getData());
            $plainPassword = (string) $form->get('plainPassword')->getData();

            if ($email !== '' && $plainPassword === '') {
                $form->get('plainPassword')->addError(new FormError('Please enter an initial password for the new account.'));
            } elseif ($email === '' && $plainPassword !== '') {
                $form->get('email')->addError(new FormError('Please enter an email address for the new account.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $email = trim((string) $form->get('email')->getData());
            $plainPassword = (string) $form->get('plainPassword')->getData();

            if ($email !== '' && $plainPassword !== '') {
                $user = new User();
                $user->setEmail($email);
                $user->setRoles(['ROLE_PRATICIEN']);
                $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

                $entityManager->persist($user);
                $praticien->setUser($user);
            } elseif ($praticien->getUser() instanceof User) {
                $this->ensurePraticienRole($praticien->getUser());
            }

            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photo')->getData();

            if ($photoFile instanceof UploadedFile) {
                $newFilename = $this->uploadPhoto($photoFile, $filesystem, $praticiensDirectory);
                $praticien->setPhoto($newFilename);
            }

            $entityManager->persist($praticien);
            $entityManager->flush();

            return $this->redirectToRoute('app_praticien_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('praticien/new.html.twig', [
            'praticien' => $praticien,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_praticien_show', methods: ['GET'])]
    public function show(Praticien $praticien): Response
    {
        return $this->render('praticien/show.html.twig', [
            'praticien' => $praticien,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_praticien_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(
        Request $request,
        Praticien $praticien,
        EntityManagerInterface $entityManager,
        Filesystem $filesystem,
        #[Autowire('%praticiens_directory%')] string $praticiensDirectory,
    ): Response {
        $oldPhoto = $praticien->getPhoto();
        $form = $this->createForm(PraticienType::class, $praticien);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($praticien->getUser() instanceof User) {
                $this->ensurePraticienRole($praticien->getUser());
            }

            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photo')->getData();

            if ($photoFile instanceof UploadedFile) {
                $newFilename = $this->uploadPhoto($photoFile, $filesystem, $praticiensDirectory);
                $praticien->setPhoto($newFilename);
                $this->removePhoto($oldPhoto, $filesystem, $praticiensDirectory);
            } else {
                $praticien->setPhoto($oldPhoto);
            }

            $entityManager->flush();

            return $this->redirectToRoute('app_praticien_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('praticien/edit.html.twig', [
            'praticien' => $praticien,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_praticien_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(
        Request $request,
        Praticien $praticien,
        EntityManagerInterface $entityManager,
        Filesystem $filesystem,
        #[Autowire('%praticiens_directory%')] string $praticiensDirectory,
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$praticien->getId(), $request->getPayload()->getString('_token'))) {
            $photo = $praticien->getPhoto();
            $entityManager->remove($praticien);
            $entityManager->flush();
            $this->removePhoto($photo, $filesystem, $praticiensDirectory);
        }

        return $this->redirectToRoute('app_praticien_index', [], Response::HTTP_SEE_OTHER);
    }

    private function ensurePraticienRole(User $user): void
    {
        $roles = $user->getRoles();
        if (!in_array('ROLE_PRATICIEN', $roles, true)) {
            $roles[] = 'ROLE_PRATICIEN';
            $user->setRoles(array_values(array_unique($roles)));
        }
    }

    private function uploadPhoto(UploadedFile $photoFile, Filesystem $filesystem, string $directory): string
    {
        $filesystem->mkdir($directory);
        $extension = $photoFile->guessExtension() ?: 'bin';
        $filename = uniqid('praticien_', true).'.'.$extension;

        try {
            $photoFile->move($directory, $filename);
        } catch (FileException $e) {
            throw new \RuntimeException('Failed to upload practitioner photo.', 0, $e);
        }

        return $filename;
    }

    private function removePhoto(?string $filename, Filesystem $filesystem, string $directory): void
    {
        if (!$filename) {
            return;
        }

        $filePath = rtrim($directory, '/\\').DIRECTORY_SEPARATOR.$filename;
        if ($filesystem->exists($filePath)) {
            $filesystem->remove($filePath);
        }
    }
}