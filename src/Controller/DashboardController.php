<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

/**
 * Pages for people: the newest imports and what became of them. They only read.
 *
 * AbstractController is Symfony's base class for controllers. It is used here for one
 * thing, render(), which fills a template and returns the HTML as a response.
 */
final class DashboardController extends AbstractController
{
    // How many rows a list on the first page shows.
    private const ROWS = 10;

    // How many rows of one import are shown at a time.
    private const PAGE_SIZE = 50;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // The bare address has no page of its own: it sends the browser on to the dashboard.
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): RedirectResponse
    {
        return $this->redirectToRoute('dashboard');
    }

    // The name is what a template uses to make a link to this address: path('dashboard').
    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function index(): Response
    {
        $imports = $this->entityManager->getRepository(Import::class);
        $products = $this->entityManager->getRepository(Product::class);
        $droppedProducts = $this->entityManager->getRepository(DroppedProduct::class);

        // An ID begins with the time it was made, so the highest IDs are the newest rows.
        $newestFirst = ['id' => 'DESC'];

        // The template is templates/dashboard.html.twig. It gets the values under these names.
        return $this->render('dashboard.html.twig', [
            'importCount' => $imports->count([]),
            'productCount' => $products->count([]),
            'droppedCount' => $droppedProducts->count([]),
            'imports' => $imports->findBy([], $newestFirst, self::ROWS),
            'products' => $products->findBy([], $newestFirst, self::ROWS),
            'droppedProducts' => $droppedProducts->findBy([], $newestFirst, self::ROWS),
        ]);
    }

    // One import with everything it holds, a page at a time. Symfony loads the import with
    // the ID of the address itself, and answers 404 if there is none.
    #[Route('/dashboard/imports/{id}', name: 'dashboard_import', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    public function import(Import $import, Request $request): Response
    {
        // The page shows one of two lists: the products, or with ?view=dropped the dropped rows.
        $showDropped = $request->query->get('view') === 'dropped';
        $rows = $this->entityManager->getRepository($showDropped ? DroppedProduct::class : Product::class);

        // The same rules for ?page= as in the API. The size of a page is fixed here.
        $pagination = Pagination::fromQuery($request->query->get('page'), (string) self::PAGE_SIZE);

        return $this->render('import.html.twig', [
            'import' => $import,
            'view' => $showDropped ? 'dropped' : 'products',
            // In the order the rows were saved, which is the order of the file.
            'rows' => $rows->findBy(['import' => $import], ['id' => 'ASC'], $pagination->limit, $pagination->offset()),
            'page' => $pagination->page,
            'pages' => $pagination->pages($rows->count(['import' => $import])),
        ]);
    }
}
