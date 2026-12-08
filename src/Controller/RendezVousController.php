<?php

namespace App\Controller;

use App\Entity\Praticien;
use App\Entity\RendezVous;
use App\Entity\Service;
use App\Entity\User;
use App\Form\RendezVousType;
use App\Repository\PraticienRepository;
use App\Repository\RendezVousRepository;
use App\Repository\ServiceRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/rendez/vous')]
#[IsGranted('ROLE_USER')]
final class RendezVousController extends AbstractController
{
    #[Route(name: 'app_rendez_vous_index', methods: ['GET'])]
    public function index(RendezVousRepository $rendezVousRepository): Response
    {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $user = $this->getUser();

        $rendezVouses = $isAdmin
            ? $rendezVousRepository->findAll()
            : $rendezVousRepository->findBy(['patient' => $user], ['dateHeure' => 'ASC']);

        $allAppointments = $rendezVousRepository->findAll();
        $takenSlots = [];
        foreach ($allAppointments as $item) {
            if ($item->getStatut() !== 'annule' && $item->getDateHeure() !== null) {
                $takenSlots[] = $item->getDateHeure()->format('Y-m-d H:i');
            }
        }
        $takenSlots = array_values(array_unique($takenSlots));
        sort($takenSlots);

        return $this->render('rendez_vous/index.html.twig', [
            'rendez_vouses' => $rendezVouses,
            'taken_slots' => $takenSlots,
        ]);
    }

    #[Route('/available-praticiens', name: 'app_rendez_vous_available_praticiens', methods: ['GET'])]
    public function availablePraticiens(
        Request $request,
        ServiceRepository $serviceRepository,
        PraticienRepository $praticienRepository,
        RendezVousRepository $rendezVousRepository
    ): JsonResponse {
        $serviceId = $request->query->getInt('serviceId');
        $dateHeureRaw = (string) $request->query->get('dateHeure', '');

        if ($serviceId <= 0 || $dateHeureRaw === '') {
            return $this->json([]);
        }

        $service = $serviceRepository->find($serviceId);
        if (!$service instanceof Service) {
            return $this->json([]);
        }

        $requestedStart = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $dateHeureRaw)
            ?: \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s', $dateHeureRaw);

        if (!$requestedStart instanceof \DateTimeImmutable) {
            return $this->json([]);
        }

        $durationMinutes = $service->getDuree() ?? 30;
        $requestedEnd = $requestedStart->modify(sprintf('+%d minutes', $durationMinutes));

        $matchingPraticiens = $this->findPraticiensForService($praticienRepository, $service);

        $available = [];
        foreach ($matchingPraticiens as $praticien) {
            if (!$this->isPraticienBusy($rendezVousRepository, $praticien, $requestedStart, $requestedEnd)) {
                $available[] = [
                    'id' => $praticien->getId(),
                    'label' => sprintf('Dr. %s %s', $praticien->getNom(), $praticien->getPrenom()),
                ];
            }
        }

        return $this->json($available);
    }

    #[Route('/new', name: 'app_rendez_vous_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        RendezVousRepository $rendezVousRepository,
    ): Response {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        $rendezVou = new RendezVous();
        if (!$isAdmin) {
            $rendezVou->setPatient($currentUser);
            $rendezVou->setStatut('en_attente');
        }

        $form = $this->createForm(RendezVousType::class, $rendezVou, [
            'is_admin' => $isAdmin,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$isAdmin || $rendezVou->getPatient() === null) {
                $rendezVou->setPatient($currentUser);
            }
            if (!$isAdmin || $rendezVou->getStatut() === null || $rendezVou->getStatut() === '') {
                $rendezVou->setStatut('en_attente');
            }

            $selectedDate = $rendezVou->getDateHeure();
            $selectedPraticien = method_exists($rendezVou, 'getPraticien') ? $rendezVou->getPraticien() : null;
            $selectedService = method_exists($rendezVou, 'getService') ? $rendezVou->getService() : null;

            if ($selectedDate !== null && $selectedPraticien instanceof Praticien) {
                $start = \DateTimeImmutable::createFromInterface($selectedDate);
                $duration = ($selectedService instanceof Service && $selectedService->getDuree() !== null)
                    ? $selectedService->getDuree()
                    : 30;
                $end = $start->modify(sprintf('+%d minutes', $duration));

                if ($this->isPraticienBusy($rendezVousRepository, $selectedPraticien, $start, $end)) {
                    $form->get('praticien')->addError(new FormError('This practitioner is already booked at the selected date and time.'));
                }
            }

            if ($form->isValid()) {
                $entityManager->persist($rendezVou);
                $entityManager->flush();

                return $this->redirectToRoute('app_rendez_vous_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('rendez_vous/new.html.twig', [
            'rendez_vou' => $rendezVou,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_rendez_vous_show', methods: ['GET'])]
    public function show(RendezVous $rendezVou): Response
    {
        if (!$this->isGranted('ROLE_ADMIN') && $rendezVou->getPatient() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('rendez_vous/show.html.twig', [
            'rendez_vou' => $rendezVou,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_rendez_vous_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(Request $request, RendezVous $rendezVou, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(RendezVousType::class, $rendezVou, [
            'is_admin' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('app_rendez_vous_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('rendez_vous/edit.html.twig', [
            'rendez_vou' => $rendezVou,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_rendez_vous_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, RendezVous $rendezVou, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$rendezVou->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($rendezVou);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_rendez_vous_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * @return Praticien[]
     */
    private function findPraticiensForService(PraticienRepository $praticienRepository, Service $service): array
    {
        $qb = $praticienRepository->createQueryBuilder('p');
        $metadata = $praticienRepository->getClassMetadata();

        if ($metadata->hasAssociation('specialite')) {
            $qb->andWhere('p.specialite = :service')
                ->setParameter('service', $service);
        } elseif ($metadata->hasField('specialite')) {
            $qb->andWhere('p.specialite = :titre OR p.specialite = :id')
                ->setParameter('titre', (string) $service->getTitre())
                ->setParameter('id', (string) $service->getId());
        }

        return $qb->orderBy('p.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function isPraticienBusy(
        RendezVousRepository $rendezVousRepository,
        Praticien $praticien,
        \DateTimeImmutable $requestedStart,
        \DateTimeImmutable $requestedEnd
    ): bool {
        if (!method_exists(RendezVous::class, 'getPraticien')) {
            return false;
        }

        $dayStart = $requestedStart->setTime(0, 0, 0);
        $dayEnd = $requestedStart->setTime(23, 59, 59);

        $appointments = $rendezVousRepository->createQueryBuilder('r')
            ->andWhere('r.praticien = :praticien')
            ->andWhere('r.dateHeure BETWEEN :dayStart AND :dayEnd')
            ->andWhere('r.statut != :cancelled OR r.statut IS NULL')
            ->setParameter('praticien', $praticien)
            ->setParameter('dayStart', $dayStart)
            ->setParameter('dayEnd', $dayEnd)
            ->setParameter('cancelled', 'annule')
            ->getQuery()
            ->getResult();

        foreach ($appointments as $existing) {
            $existingDate = $existing->getDateHeure();
            if ($existingDate === null) {
                continue;
            }

            $existingStart = \DateTimeImmutable::createFromInterface($existingDate);
            $existingDuration = (method_exists($existing, 'getService') && $existing->getService()?->getDuree() !== null)
                ? $existing->getService()->getDuree()
                : 30;
            $existingEnd = $existingStart->modify(sprintf('+%d minutes', $existingDuration));

            if ($requestedStart < $existingEnd && $existingStart < $requestedEnd) {
                return true;
            }
        }

        return false;
    }
}