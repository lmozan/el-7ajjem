<?php

namespace App\Controller\Admin;

use App\Entity\Service;
use App\Form\ServiceType;
use App\Repository\ReservationRepository;
use App\Repository\ServiceRepository;
use App\Service\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * CRUD des services (espace admin).
 * Double protection : access_control sur ^/admin (security.yaml) + IsGranted ici.
 */
#[Route('/admin/service')]
#[IsGranted('ROLE_ADMIN')]
final class ServiceController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ImageUploader $imageUploader,
    ) {
    }

    #[Route(name: 'admin_service_index', methods: ['GET'])]
    public function index(ServiceRepository $serviceRepository): Response
    {
        return $this->render('admin/service/index.html.twig', [
            'services' => $serviceRepository->findAllOrdered(),
        ]);
    }

    #[Route('/new', name: 'admin_service_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $service = new Service();
        $form = $this->createForm(ServiceType::class, $service, ['require_image' => true]);
        $form->handleRequest($request);

        // isValid() : contraintes de l'entité + type réel de l'image + jeton CSRF
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile $imageFile */
            $imageFile = $form->get('imageFile')->getData();
            $service->setImageFilename($this->imageUploader->upload($imageFile));

            $this->entityManager->persist($service);
            $this->entityManager->flush();

            $this->addFlash('success', 'Service créé.');

            return $this->redirectToRoute('admin_service_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/service/new.html.twig', [
            'service' => $service,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'admin_service_show', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function show(Service $service): Response
    {
        return $this->render('admin/service/show.html.twig', [
            'service' => $service,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_service_edit', requirements: ['id' => Requirement::DIGITS], methods: ['GET', 'POST'])]
    public function edit(Request $request, Service $service): Response
    {
        $form = $this->createForm(ServiceType::class, $service, ['require_image' => false]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $imageFile */
            $imageFile = $form->get('imageFile')->getData();
            if (null !== $imageFile) {
                $oldFilename = $service->getImageFilename();
                $service->setImageFilename($this->imageUploader->upload($imageFile));
                $this->imageUploader->remove($oldFilename);
            }

            $this->entityManager->flush();

            $this->addFlash('success', 'Service modifié.');

            return $this->redirectToRoute('admin_service_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/service/edit.html.twig', [
            'service' => $service,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/delete', name: 'admin_service_delete', requirements: ['id' => Requirement::DIGITS], methods: ['POST'])]
    public function delete(Request $request, Service $service, ReservationRepository $reservationRepository): Response
    {
        // Suppression = action sensible : POST uniquement + jeton CSRF propre à ce service
        if (!$this->isCsrfTokenValid('delete-service-'.$service->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'Jeton de sécurité invalide, suppression annulée.');

            return $this->redirectToRoute('admin_service_index', [], Response::HTTP_SEE_OTHER);
        }

        // Un service déjà réservé est conservé pour l'historique : on le désactive à la place
        if ($reservationRepository->countForService((int) $service->getId()) > 0) {
            $this->addFlash('warning', 'Ce service a déjà des réservations : il ne peut pas être supprimé. Décochez « Service proposé aux clients » pour le masquer.');

            return $this->redirectToRoute('admin_service_index', [], Response::HTTP_SEE_OTHER);
        }

        $filename = $service->getImageFilename();
        $this->entityManager->remove($service);
        $this->entityManager->flush();
        $this->imageUploader->remove($filename);

        $this->addFlash('success', 'Service supprimé.');

        return $this->redirectToRoute('admin_service_index', [], Response::HTTP_SEE_OTHER);
    }
}
