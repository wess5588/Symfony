<?php

namespace App\Controller;

use App\Entity\Ordonnance;
use App\Entity\Praticien;
use App\Entity\User;
use App\Form\OrdonnanceType;
use App\Repository\OrdonnanceRepository;
use App\Repository\PraticienRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/ordonnance')]
#[IsGranted('ROLE_USER')]
final class OrdonnanceController extends AbstractController
{
    #[Route(name: 'app_ordonnance_index', methods: ['GET'])]
    public function index(OrdonnanceRepository $ordonnanceRepository, PraticienRepository $praticienRepository): Response
    {
        if ($this->isGranted('ROLE_ADMIN')) {
            $ordonnances = $ordonnanceRepository->findBy([], ['dateCreation' => 'DESC']);
        } elseif ($this->isGranted('ROLE_PRATICIEN')) {
            $praticien = $praticienRepository->findOneBy(['user' => $this->getUser()]);
            $ordonnances = $praticien
                ? $ordonnanceRepository->findBy(['praticien' => $praticien], ['dateCreation' => 'DESC'])
                : [];
        } else {
            $ordonnances = $ordonnanceRepository->findBy(['patient' => $this->getUser()], ['dateCreation' => 'DESC']);
        }

        return $this->render('ordonnance/index.html.twig', [
            'ordonnances' => $ordonnances,
        ]);
    }

    #[Route('/new', name: 'app_ordonnance_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_PRATICIEN')]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        PraticienRepository $praticienRepository,
    ): Response {
        $ordonnance = new Ordonnance();
        if ($ordonnance->getDateCreation() === null) {
            $ordonnance->setDateCreation(new \DateTime());
        }

        $currentPraticien = $this->resolveCurrentPraticien($praticienRepository);
        if ($currentPraticien instanceof Praticien) {
            $ordonnance->setPraticien($currentPraticien);
        }

        $form = $this->createForm(OrdonnanceType::class, $ordonnance);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if ($currentPraticien instanceof Praticien && !$this->isGranted('ROLE_ADMIN')) {
                $ordonnance->setPraticien($currentPraticien);
            }

            $entityManager->persist($ordonnance);
            $entityManager->flush();

            return $this->redirectToRoute('app_ordonnance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ordonnance/new.html.twig', [
            'ordonnance' => $ordonnance,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_ordonnance_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Ordonnance $ordonnance): Response
    {
        $isAdmin = $this->isGranted('ROLE_ADMIN');
        $isPractitionerForRecord = $this->isGranted('ROLE_PRATICIEN')
            && $ordonnance->getPraticien()?->getUser() === $this->getUser();
        $isPatientForRecord = $ordonnance->getPatient() === $this->getUser();

        if (!$isAdmin && !$isPractitionerForRecord && !$isPatientForRecord) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('ordonnance/show.html.twig', [
            'ordonnance' => $ordonnance,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_ordonnance_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_PRATICIEN')]
    public function edit(
        Request $request,
        Ordonnance $ordonnance,
        EntityManagerInterface $entityManager,
        PraticienRepository $praticienRepository,
    ): Response
    {
        if (!$this->isGranted('ROLE_ADMIN') && $ordonnance->getPraticien()?->getUser() !== $this->getUser()) {
            throw $this->createAccessDeniedException();
        }

        $form = $this->createForm(OrdonnanceType::class, $ordonnance);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (!$this->isGranted('ROLE_ADMIN')) {
                $currentPraticien = $praticienRepository->findOneBy(['user' => $this->getUser()]);
                if (!$currentPraticien || $ordonnance->getPraticien() !== $currentPraticien) {
                    throw $this->createAccessDeniedException();
                }
            }
            $entityManager->flush();

            return $this->redirectToRoute('app_ordonnance_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('ordonnance/edit.html.twig', [
            'ordonnance' => $ordonnance,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'app_ordonnance_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Ordonnance $ordonnance, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$ordonnance->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($ordonnance);
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_ordonnance_index', [], Response::HTTP_SEE_OTHER);
    }

    private function resolveCurrentPraticien(PraticienRepository $praticienRepository): ?Praticien
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return null;
        }

        return $praticienRepository->findOneBy(['user' => $user]);
    }
}
