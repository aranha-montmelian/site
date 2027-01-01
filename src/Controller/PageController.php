<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class PageController extends AbstractController
{
    public function __construct(private readonly bool $classementsEnabled)
    {
    }

    #[Route('/', name: 'home')]
    public function home(): Response
    {
        return $this->render('page/home.html.twig');
    }

    #[Route('/planning', name: 'planning')]
    public function planning(): Response
    {
        return $this->render('page/planning.html.twig');
    }

    #[Route('/tarifs', name: 'tarifs')]
    public function tarifs(): Response
    {
        return $this->render('page/tarifs.html.twig');
    }

    #[Route('/club', name: 'club')]
    public function club(): Response
    {
        return $this->render('page/club.html.twig');
    }

    #[Route('/mentions-legales', name: 'mentions')]
    public function mentions(): Response
    {
        return $this->render('page/mentions.html.twig');
    }

    /**
     * Rendered by app:build into 404.html, which Cloudflare Pages serves for any unknown address.
     */
    #[Route('/404', name: 'not_found')]
    public function notFound(): Response
    {
        return $this->render('page/404.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }

    #[Route('/competitions', name: 'competitions')]
    public function competitions(): Response
    {
        if (!$this->classementsEnabled) {
            throw $this->createNotFoundException();
        }

        return $this->render('page/competitions.html.twig');
    }
}
