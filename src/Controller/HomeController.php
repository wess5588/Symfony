<?php

namespace App\Controller;

use App\Repository\ServiceRepository;
use App\Repository\OrdonnanceRepository;
use App\Repository\RendezVousRepository;
use App\Repository\PraticienRepository;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class HomeController extends AbstractController
{
    public function index(ServiceRepository $serviceRepository): Response
    {
        return $this->render('home/index.html.twig', [
            'services' => $serviceRepository->findBy([], ['titre' => 'ASC']),
        ]);
    }

    #[IsGranted('ROLE_USER')]
    public function dashboard(
        RendezVousRepository $rendezVousRepository,
        OrdonnanceRepository $ordonnanceRepository,
        PraticienRepository $praticienRepository,
    ): Response {
        if ($this->isGranted('ROLE_ADMIN')) {
            return $this->redirectToRoute('app_rendez_vous_index');
        }

        if ($this->isGranted('ROLE_PRATICIEN')) {
            $praticien = $praticienRepository->findOneBy(['user' => $this->getUser()]);
            if ($praticien === null) {
                throw $this->createAccessDeniedException('This account is not linked to a practitioner profile.');
            }

            $now = new \DateTime();
            $appointments = $rendezVousRepository->findBy(['praticien' => $praticien], ['dateHeure' => 'ASC']);
            $upcomingAppointments = array_values(array_filter(
                $appointments,
                static fn ($appointment): bool => $appointment->getDateHeure() !== null
                    && $appointment->getDateHeure() >= $now
                    && $appointment->getStatut() !== 'annule',
            ));
            $pastAppointments = array_values(array_filter(
                $appointments,
                static fn ($appointment): bool => $appointment->getDateHeure() !== null
                    && $appointment->getDateHeure() < $now
                    && $appointment->getStatut() !== 'annule',
            ));

            return $this->render('home/praticien_dashboard.html.twig', [
                'praticien' => $praticien,
                'upcoming_appointments' => $upcomingAppointments,
                'past_appointments' => array_reverse($pastAppointments),
                'prescriptions' => $ordonnanceRepository->findBy(['praticien' => $praticien], ['dateCreation' => 'DESC']),
                'patient_count' => count(array_unique(array_map(static fn ($appointment) => $appointment->getPatient()?->getId(), $pastAppointments))),
            ]);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $appointments = $rendezVousRepository->findBy(['patient' => $user], ['dateHeure' => 'ASC']);
        $upcomingAppointments = array_values(array_filter(
            $appointments,
            static fn ($appointment): bool => $appointment->getDateHeure() !== null
                && $appointment->getDateHeure() >= new \DateTime()
                && $appointment->getStatut() !== 'annule',
        ));

        return $this->render('home/dashboard.html.twig', [
            'upcoming_appointments' => array_slice($upcomingAppointments, 0, 5),
            'recent_prescriptions' => $ordonnanceRepository->findBy(
                ['patient' => $user],
                ['dateCreation' => 'DESC'],
                5,
            ),
            'appointment_count' => count($appointments),
            'prescription_count' => $ordonnanceRepository->count(['patient' => $user]),
        ]);
    }
}
