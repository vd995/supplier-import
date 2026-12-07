<?php

declare(strict_types=1);

namespace App\Controller;

use App\Api\Pagination;
use App\Api\Presenter;
use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;
use App\Import\ImportStarter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

// Every address in this class begins with /api/imports.
#[Route('/api/imports')]
final class ImportController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ImportStarter $starter,
        private readonly Presenter $presenter,
    ) {
    }

    // Takes an uploaded CSV file and starts an import, in the same way as the app:import
    // command. The answer comes at once, before the import has run: 202 means "accepted,
    // the work follows". The file is sent as the form field "file".
    #[Route('', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        // A request larger than PHP accepts arrives here without its file, so the size
        // is looked at first.
        $limit = UploadedFile::getMaxFilesize();
        if ((int) $request->headers->get('Content-Length') > $limit) {
            throw new HttpException(Response::HTTP_REQUEST_ENTITY_TOO_LARGE, sprintf('The file is too large. The limit is %d MB.', intdiv((int) $limit, 1024 * 1024)));
        }

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw new BadRequestHttpException('No file was sent. Send the CSV file in a form field named file.');
        }

        // For example an upload that broke off halfway.
        if (!$file->isValid()) {
            throw new BadRequestHttpException('The file did not arrive completely. Send it again.');
        }

        $import = $this->starter->start($file->getPathname());

        return new JsonResponse($this->presenter->import($import), Response::HTTP_ACCEPTED);
    }

    // The summary of one import. The address only matches when {id} has the form of a
    // UUID. Symfony then loads the import with that ID itself, and answers 404 if there
    // is none.
    #[Route('/{id}', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    public function show(Import $import): JsonResponse
    {
        return new JsonResponse($this->presenter->import($import));
    }

    // The imported products of one import, a page at a time: ?page=2&limit=50
    #[Route('/{id}/products', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    public function products(Import $import, Request $request): JsonResponse
    {
        $pagination = Pagination::fromQuery($request->query->get('page'), $request->query->get('limit'));
        $repository = $this->entityManager->getRepository(Product::class);

        // In the order they were saved, which is the order of the file.
        $products = $repository->findBy(['import' => $import], ['id' => 'ASC'], $pagination->limit, $pagination->offset());

        return $this->page(
            array_map(fn (Product $product): array => $this->presenter->product($product), $products),
            $pagination,
            $repository->count(['import' => $import]),
        );
    }

    // The rows of one import that were not imported, with the reason for each. Paged in
    // the same way as the products.
    #[Route('/{id}/dropped', methods: ['GET'], requirements: ['id' => Requirement::UUID])]
    public function dropped(Import $import, Request $request): JsonResponse
    {
        $pagination = Pagination::fromQuery($request->query->get('page'), $request->query->get('limit'));
        $repository = $this->entityManager->getRepository(DroppedProduct::class);

        $droppedProducts = $repository->findBy(['import' => $import], ['id' => 'ASC'], $pagination->limit, $pagination->offset());

        return $this->page(
            array_map(fn (DroppedProduct $droppedProduct): array => $this->presenter->droppedProduct($droppedProduct), $droppedProducts),
            $pagination,
            $repository->count(['import' => $import]),
        );
    }

    /**
     * One page of a list, together with where it stands in the whole list.
     *
     * @param list<array<string, mixed>> $rows  the rows of this page
     * @param int                        $total how many rows the whole list has
     */
    private function page(array $rows, Pagination $pagination, int $total): JsonResponse
    {
        return new JsonResponse([
            'data' => $rows,
            'page' => $pagination->page,
            'limit' => $pagination->limit,
            'total' => $total,
            'pages' => $pagination->pages($total),
        ]);
    }
}
