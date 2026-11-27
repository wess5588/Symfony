<?php

namespace App\Controller;

use App\Entity\RendezVous;
use App\Entity\User;
use App\Form\RendezVousType;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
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
            if ($selectedDate !== null && $this->isSlotTaken($rendezVousRepository, $selectedDate)) {
                $form->get('dateHeure')->addError(new FormError('This date and time slot is already booked.'));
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

    private function isSlotTaken(RendezVousRepository $repository, \DateTimeInterface $targetDate): bool
    {
        $targetFormatted = $targetDate->format('Y-m-d H:i');
        foreach ($repository->findAll() as $existing) {
            if ($existing->getStatut() === 'annule' || $existing->getDateHeure() === null) {
                continue;
            }
            if ($existing->getDateHeure()->format('Y-m-d H:i') === $targetFormatted) {
                return true;
            }
        }

        return false;
    }
}