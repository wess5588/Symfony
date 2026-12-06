<?php

namespace App\Controller;

use App\Entity\Service;
use App\Form\ServiceType;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/service')]
final class ServiceController extends AbstractController
{
    private const SERVICES_UPLOAD_DIR = 'public/uploads/services';

    #[Route(name: 'app_service_index', methods: ['GET'])]
    public function index(Request $request, ServiceRepository $serviceRepository): Response
    {
        $q = trim($request->query->getString('q'));
        $maxPrixRaw = trim($request->query->getString('maxPrix'));
        $maxDureeRaw = trim($request->query->getString('maxDuree'));

        $maxPrix = ($maxPrixRaw !== '' && is_numeric($maxPrixRaw) && (float) $maxPrixRaw >= 0)
            ? (float) $maxPrixRaw
            : null;
        $maxDuree = ($maxDureeRaw !== '' && ctype_digit($maxDureeRaw) && (int) $maxDureeRaw > 0)
            ? (int) $maxDureeRaw
            : null;

        return $this->render('service/index.html.twig', [
            'services' => $serviceRepository->search($q, $maxPrix, $maxDuree),
            'filters' => [
                'q' => $q,
                'maxPrix' => $maxPrix !== null ? (string) $maxPrix : '',
                'maxDuree' => $maxDuree !== null ? (string) $maxDuree : '',
            ],
        ]);
    }

    #[Route('/new', name: 'app_service_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function new(Request $request, EntityManagerInterface $entityManager, Filesystem $filesystem): Response
    {
        $service = new Service();
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $imageFile */
            $imageFile = $form->get('image')->getData();

            $newFilename = null;
            if ($imageFile instanceof UploadedFile) {
                try {
                    $newFilename = $this->storeServiceImage($imageFile, $filesystem);
                } catch (FileException $exception) {
                    $form->get('image')->addError(new FormError('The image could not be saved. Please try another file.'));
                }
            }

            if ($form->isValid()) {
                if ($newFilename !== null) {
                    $service->setImage($newFilename);
                }
                $entityManager->persist($service);
                $entityManager->flush();

                return $this->redirectToRoute('app_service_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('service/new.html.twig', [
            'service' => $service,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_service_show',requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Service $service): Response
    {
        return $this->render('service/show.html.twig', [
            'service' => $service,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_service_edit',requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, Service $service, EntityManagerInterface $entityManager, Filesystem $filesystem): Response
    {
        $form = $this->createForm(ServiceType::class, $service);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $imageFile */
            $imageFile = $form->get('image')->getData();

            $newFilename = null;
            $oldFilename = $service->getImage();
            if ($imageFile instanceof UploadedFile) {
                $oldFilename = $service->getImage();
                try {
                    $newFilename = $this->storeServiceImage($imageFile, $filesystem);
                } catch (FileException $exception) {
                    $form->get('image')->addError(new FormError('The image could not be saved. Please try another file.'));
                }
            }

            if ($form->isValid()) {
                if ($newFilename !== null) {
                    $service->setImage($newFilename);
                }
                $entityManager->flush();
                if ($newFilename !== null && $oldFilename !== null) {
                    $this->removeServiceImage($oldFilename, $filesystem);
                }

                return $this->redirectToRoute('app_service_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('service/edit.html.twig', [
            'service' => $service,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_service_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Service $service, EntityManagerInterface $entityManager, Filesystem $filesystem): Response
    {
        if ($this->isCsrfTokenValid('delete'.$service->getId(), $request->getPayload()->getString('_token'))) {
            $filename = $service->getImage();
            $entityManager->remove($service);
            $entityManager->flush();
            if ($filename) {
                $this->removeServiceImage($filename, $filesystem);
            }
        }

        return $this->redirectToRoute('app_service_index', [], Response::HTTP_SEE_OTHER);
    }

    private function storeServiceImage(UploadedFile $imageFile, Filesystem $filesystem): string
    {
        $extension = $imageFile->guessExtension();
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new FileException('Unsupported image type.');
        }

        $directory = $this->getParameter('kernel.project_dir').DIRECTORY_SEPARATOR.self::SERVICES_UPLOAD_DIR;
        $filesystem->mkdir($directory);
        $filename = bin2hex(random_bytes(16)).'.'.$extension;
        $imageFile->move($directory, $filename);

        return $filename;
    }

    private function removeServiceImage(string $filename, Filesystem $filesystem): void
    {
        $filePath = $this->getParameter('kernel.project_dir').DIRECTORY_SEPARATOR.self::SERVICES_UPLOAD_DIR.DIRECTORY_SEPARATOR.$filename;
        if ($filesystem->exists($filePath)) {
            $filesystem->remove($filePath);
        }
    }
}
