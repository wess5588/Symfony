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
use Doctrine\DBAL\LockMode;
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
    public function index(
        RendezVousRepository $rendezVousRepository,
        PraticienRepository $praticienRepository,
    ): Response
    {
        $user = $this->getUser();

        if ($this->isGranted('ROLE_ADMIN')) {
            $rendezVouses = $rendezVousRepository->findBy([], ['dateHeure' => 'ASC']);
        } elseif ($this->isGranted('ROLE_PRATICIEN')) {
            $praticien = $praticienRepository->findOneBy(['user' => $user]);
            $rendezVouses = $praticien
                ? $rendezVousRepository->findBy(['praticien' => $praticien], ['dateHeure' => 'ASC'])
                : [];
        } else {
            $rendezVouses = $rendezVousRepository->findBy(['patient' => $user], ['dateHeure' => 'ASC']);
        }

        $allAppointments = $this->isGranted('ROLE_ADMIN')
            ? $rendezVousRepository->findAll()
            : $rendezVouses;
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
        if ($serviceId <= 0) {
            return $this->json([]);
        }

        $service = $serviceRepository->find($serviceId);
        if (!$service instanceof Service) {
            return $this->json([]);
        }

        $matchingPraticiens = $this->findPraticiensForService($praticienRepository, $service);
        return $this->json(array_map(static fn (Praticien $praticien): array => [
            'id' => $praticien->getId(),
            'label' => sprintf('Dr. %s %s', $praticien->getNom(), $praticien->getPrenom()),
        ], $matchingPraticiens));
    }

    #[Route('/new', name: 'app_rendez_vous_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        RendezVousRepository $rendezVousRepository,
        PraticienRepository $praticienRepository,
    ): Response {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $isPraticien = $this->isGranted('ROLE_PRATICIEN') && !$isAdmin;
        /** @var User $currentUser */
        $currentUser = $this->getUser();

        $rendezVou = new RendezVous();
        $currentPraticien = $isPraticien ? $praticienRepository->findOneBy(['user' => $currentUser]) : null;
        if ($isPraticien && !$currentPraticien instanceof Praticien) {
            throw $this->createAccessDeniedException('This account is not linked to a practitioner profile.');
        }
        if ($isPraticien) {
            $rendezVou->setPraticien($currentPraticien);
            $rendezVou->setStatut('en_attente');
        } elseif (!$isAdmin) {
            $rendezVou->setPatient($currentUser);
            $rendezVou->setStatut('en_attente');
        }

        $form = $this->createForm(RendezVousType::class, $rendezVou, [
            'is_admin' => $isAdmin,
            'is_praticien' => $isPraticien,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($isPraticien) {
                $rendezVou->setPraticien($currentPraticien);
            }
            if (!$isAdmin && !$isPraticien || $rendezVou->getPatient() === null) {
                $rendezVou->setPatient($currentUser);
            }
            if (!$isAdmin || $rendezVou->getStatut() === null || $rendezVou->getStatut() === '') {
                $rendezVou->setStatut('en_attente');
            }

            $selectedDate = $rendezVou->getDateHeure();
            $selectedPraticien = method_exists($rendezVou, 'getPraticien') ? $rendezVou->getPraticien() : null;
            $selectedService = method_exists($rendezVou, 'getService') ? $rendezVou->getService() : null;

            if (!$isAdmin && $selectedDate !== null && $selectedDate <= new \DateTime()) {
                $form->get('dateHeure')->addError(new FormError('Choisissez une date et une heure dans le futur.'));
            }

            if ($selectedPraticien instanceof Praticien && $selectedService instanceof Service
                && !$this->isPraticienForService($praticienRepository, $selectedPraticien, $selectedService)) {
                $form->get('praticien')->addError(new FormError('Ce praticien ne propose pas le service sélectionné.'));
            }

            if ($rendezVou->getStatut() !== 'annule' && $selectedDate !== null && $selectedPraticien instanceof Praticien) {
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
                $bookingConflict = false;
                $entityManager->wrapInTransaction(function (EntityManagerInterface $manager) use (
                    $rendezVou,
                    $selectedDate,
                    $selectedPraticien,
                    $selectedService,
                    $rendezVousRepository,
                    &$bookingConflict,
                ): void {
                    if ($selectedDate !== null && $selectedPraticien instanceof Praticien) {
                        $manager->lock($selectedPraticien, LockMode::PESSIMISTIC_WRITE);
                        $start = \DateTimeImmutable::createFromInterface($selectedDate);
                        $duration = $selectedService instanceof Service && $selectedService->getDuree() > 0
                            ? $selectedService->getDuree()
                            : 30;
                        if ($this->isPraticienBusy(
                            $rendezVousRepository,
                            $selectedPraticien,
                            $start,
                            $start->modify(sprintf('+%d minutes', $duration)),
                        )) {
                            $bookingConflict = true;
                            return;
                        }
                    }

                    $manager->persist($rendezVou);
                });

                if ($bookingConflict) {
                    $form->get('praticien')->addError(new FormError('Ce praticien vient d’être réservé à cet horaire. Choisissez un autre créneau.'));
                } else {
                    return $this->redirectToRoute('app_rendez_vous_index', [], Response::HTTP_SEE_OTHER);
                }

            }
        }

        return $this->render('rendez_vous/new.html.twig', [
            'rendez_vou' => $rendezVou,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_rendez_vous_show',requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(RendezVous $rendezVou, PraticienRepository $praticienRepository): Response
    {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $isPatientForRecord = $rendezVou->getPatient() === $this->getUser();
        $praticien = $this->isGranted('ROLE_PRATICIEN')
            ? $praticienRepository->findOneBy(['user' => $this->getUser()])
            : null;
        $isPractitionerForRecord = $praticien !== null && $rendezVou->getPraticien() === $praticien;

        if (!$isAdmin && !$isPatientForRecord && !$isPractitionerForRecord) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('rendez_vous/show.html.twig', [
            'rendez_vou' => $rendezVou,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_rendez_vous_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function edit(
        Request $request,
        RendezVous $rendezVou,
        EntityManagerInterface $entityManager,
        PraticienRepository $praticienRepository,
    ): Response
    {
        $form = $this->createForm(RendezVousType::class, $rendezVou, [
            'is_admin' => true,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $selectedDate = $rendezVou->getDateHeure();
            $selectedPraticien = $rendezVou->getPraticien();
            $selectedService = $rendezVou->getService();

            if ($rendezVou->getStatut() !== 'annule'
                && $selectedPraticien instanceof Praticien
                && $selectedService instanceof Service
                && !$this->isPraticienForService($praticienRepository, $selectedPraticien, $selectedService)) {
                $form->get('praticien')->addError(new FormError('Ce praticien ne propose pas le service sélectionné.'));
            }

            if ($rendezVou->getStatut() !== 'annule'
                && $selectedDate !== null
                && $selectedPraticien instanceof Praticien
                && $this->isPraticienBusy(
                    $entityManager->getRepository(RendezVous::class),
                    $selectedPraticien,
                    \DateTimeImmutable::createFromInterface($selectedDate),
                    \DateTimeImmutable::createFromInterface($selectedDate)->modify(sprintf('+%d minutes', $selectedService?->getDuree() ?? 30)),
                    $rendezVou,
                )) {
                $form->get('praticien')->addError(new FormError('Ce praticien a déjà un rendez-vous à cet horaire.'));
            }

            if ($form->isValid()) {
                $entityManager->flush();

                return $this->redirectToRoute('app_rendez_vous_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('rendez_vous/edit.html.twig', [
            'rendez_vou' => $rendezVou,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_rendez_vous_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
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
            $serviceSpeciality = $this->normalizeSpeciality((string) $service->getTitre());
            return array_values(array_filter(
                $praticienRepository->findBy([], ['nom' => 'ASC']),
                fn (Praticien $praticien): bool => $this->normalizeSpeciality((string) $praticien->getSpecialite()) === $serviceSpeciality,
            ));
        }

        return $qb->orderBy('p.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function normalizeSpeciality(string $value): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $ascii) ?? '');
    }

    private function isPraticienForService(
        PraticienRepository $praticienRepository,
        Praticien $praticien,
        Service $service,
    ): bool {
        return in_array($praticien, $this->findPraticiensForService($praticienRepository, $service), true);
    }

    private function isPraticienBusy(
        RendezVousRepository $rendezVousRepository,
        Praticien $praticien,
        \DateTimeImmutable $requestedStart,
        \DateTimeImmutable $requestedEnd,
        ?RendezVous $ignoreAppointment = null,
    ): bool {
        if (!method_exists(RendezVous::class, 'getPraticien')) {
            return false;
        }

        $appointments = $rendezVousRepository->createQueryBuilder('r')
            ->andWhere('r.praticien = :praticien')
            ->andWhere('r.dateHeure < :requestedEnd')
            ->andWhere('(r.statut != :cancelled OR r.statut IS NULL)')
            ->setParameter('praticien', $praticien)
            ->setParameter('requestedEnd', $requestedEnd)
            ->setParameter('cancelled', 'annule')
            ->getQuery()
            ->getResult();

        foreach ($appointments as $existing) {
            if ($ignoreAppointment !== null && $existing->getId() === $ignoreAppointment->getId()) {
                continue;
            }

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
