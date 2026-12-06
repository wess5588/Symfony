<?php

namespace App\Controller;

use App\Entity\Praticien;
use App\Entity\User;
use App\Form\PraticienType;
use App\Repository\PraticienRepository;
use App\Repository\UserRepository;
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
        UserRepository $userRepository,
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
            if ($email !== '' && $userRepository->findOneBy(['email' => $email]) !== null) {
                $form->get('email')->addError(new FormError('Un compte utilise déjà cette adresse email.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $email = trim((string) $form->get('email')->getData());
            $plainPassword = (string) $form->get('plainPassword')->getData();

            $user = new User();
            $user->setEmail($email);
            $user->setRoles(['ROLE_PRATICIEN']);
            $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));

            $entityManager->persist($user);
            $praticien->setUser($user);

            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photo')->getData();
            if ($photoFile instanceof UploadedFile) {
                $praticien->setPhoto($this->uploadPhoto($photoFile, $filesystem, $praticiensDirectory));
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
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        Filesystem $filesystem,
        #[Autowire('%praticiens_directory%')] string $praticiensDirectory,
    ): Response {
        $oldPhoto = $praticien->getPhoto();
        $user = $praticien->getUser();

        $form = $this->createForm(PraticienType::class, $praticien, [
            'create_user' => $user === null,
            'current_email' => $user?->getEmail(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted()) {
            $email = trim((string) $form->get('email')->getData());
            $existingUser = $email !== '' ? $userRepository->findOneBy(['email' => $email]) : null;
            if ($existingUser instanceof User && $existingUser !== $user) {
                $form->get('email')->addError(new FormError('Un autre compte utilise déjà cette adresse email.'));
            }
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $email = trim((string) $form->get('email')->getData());
            $plainPassword = (string) $form->get('plainPassword')->getData();

            if (!$user instanceof User) {
                $user = new User();
                $user->setRoles(['ROLE_PRATICIEN']);
                $entityManager->persist($user);
                $praticien->setUser($user);
            }

            $user->setEmail($email);
            if ($plainPassword !== '') {
                $user->setPassword($passwordHasher->hashPassword($user, $plainPassword));
            }

            /** @var UploadedFile|null $photoFile */
            $photoFile = $form->get('photo')->getData();
            if ($photoFile instanceof UploadedFile) {
                $praticien->setPhoto($this->uploadPhoto($photoFile, $filesystem, $praticiensDirectory));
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
            $linkedUser = $praticien->getUser();

            $entityManager->remove($praticien);
            if ($linkedUser instanceof User && !in_array('ROLE_ADMIN', $linkedUser->getRoles(), true)) {
                $entityManager->remove($linkedUser);
            }
            $entityManager->flush();

            $this->removePhoto($photo, $filesystem, $praticiensDirectory);
        }

        return $this->redirectToRoute('app_praticien_index', [], Response::HTTP_SEE_OTHER);
    }

    private function uploadPhoto(UploadedFile $photoFile, Filesystem $filesystem, string $directory): string
    {
        $filesystem->mkdir($directory);
        $extension = $photoFile->guessExtension();
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new FileException('Unsupported image type.');
        }
        $filename = bin2hex(random_bytes(16)).'.'.$extension;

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
