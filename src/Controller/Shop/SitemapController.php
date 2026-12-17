<?php

declare(strict_types=1);

namespace App\Controller\Shop;

use App\Component\Shop\Sitemap;
use App\Controller\Base\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

use function hash;

final class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', methods: ['GET'])]
    public function show(Request $request, Sitemap $sitemap): Response
    {
        $xml = $sitemap->render();
        $response = new Response($xml);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic()->setMaxAge(300)->setEtag(hash('sha256', $xml));
        $response->isNotModified($request);

        return $response;
    }
}

