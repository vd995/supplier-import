<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\DroppedProduct;
use App\Entity\Import;
use App\Entity\Product;
use App\Enum\ImportStatus;
use App\Import\FeedStorage;
use App\Message\ProcessImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The whole import flow in one test: the sample feed is uploaded through the API, the
 * waiting message is handled the way the worker handles it, and the result is checked in
 * the database and through the API.
 *
 * It runs in the test environment: the database is supplier_import_test, and a message
 * waits in memory instead of in Redis.
 */
final class ImportFlowTest extends WebTestCase
{
    // The key of the test environment, set in .env.test.
    private const API_KEY = 'test-api-key';

    private KernelBrowser $client;

    private EntityManagerInterface $entityManager;

    private Application $console;

    // Set as soon as the upload has answered, so that tearDown() can remove the stored file.
    private ?string $importId = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = static::getContainer()->get(EntityManagerInterface::class);

        // The console of the application. Its first command runs right below, before any
        // request, and that order matters: a console that is first used after a request
        // makes the application reset its services, and a message that waits in memory
        // would be lost with them.
        $this->console = new Application(static::$kernel);

        // A new, empty test database for every run. Its tables are built by the migrations,
        // the same ones that build the tables of the real database.
        $this->runCommand('doctrine:database:drop', ['--force' => true, '--if-exists' => true]);
        $this->runCommand('doctrine:database:create');
        $this->runCommand('doctrine:migrations:migrate');
    }

    protected function tearDown(): void
    {
        if ($this->importId !== null) {
            $storedFile = static::getContainer()->get(FeedStorage::class)->pathFor(Uuid::fromString($this->importId));
            if (is_file($storedFile)) {
                unlink($storedFile);
            }
        }

        parent::tearDown();
    }

    public function testAnUploadedFeedIsImportedOnceItsMessageIsHandled(): void
    {
        // 1. Upload the sample feed.
        $upload = $this->upload(dirname(__DIR__, 2).'/data/sample_feed.csv');

        $this->assertResponseStatusCodeSame(202);

        // Remembered before the next checks, so that tearDown() removes the stored file even
        // when one of them fails.
        $this->importId = $upload['id'];

        $this->assertSame('pending', $upload['status']);
        $this->assertSame(0, $upload['totalProducts']);

        // The upload only handed the work over: one message was sent to the queue, and
        // nothing is imported yet.
        $this->assertCount(1, static::getContainer()->get('messenger.transport.async')->getSent());
        $this->assertSame(0, $this->entityManager->getRepository(Product::class)->count([]));

        // 2. Handle the message, as the worker does: the worker's command, for one message.
        // Should no message be waiting, the time limit ends the command after ten seconds.
        $this->runCommand('messenger:consume', ['receivers' => ['async'], '--limit' => 1, '--time-limit' => 10]);

        // 3. The final state in the database. clear() makes Doctrine forget what it has
        // loaded so far, so that the next lines read from the database.
        $this->entityManager->clear();
        $import = $this->entityManager->find(Import::class, $this->importId);

        $this->assertNotNull($import);
        $this->assertSame(ImportStatus::Completed, $import->getStatus());
        $this->assertSame(6, $import->getTotalProducts());
        $this->assertSame(4, $import->getImportedCount());
        $this->assertSame(2, $import->getDroppedCount());
        $this->assertNotNull($import->getCompletedAt());
        // One try was needed, and it was counted.
        $this->assertSame(1, $import->getAttempts());

        $this->assertSame([
            ['SKU001', 'Logitech MX Master 3S', 'LOGITECH', 8999, 150, 'Input Devices'],
            ['SKU003', 'Samsung 990 Pro 2TB', 'SAMSUNG', 17995, 0, 'Storage'],
            // In the file the name has spaces around it, and the brand is in lower case.
            ['SKU004', 'HP LaserJet Pro', 'HP', 39900, 12, 'Printers'],
            ['SKU006', 'Apple Magic Keyboard', 'APPLE', 10900, 85, 'Input Devices'],
        ], $this->productsOf($import));

        $this->assertSame([
            ['SKU002', 'Missing required field: name'],
            // Two rules match this row, and both are named.
            ['SKU005', 'Out of stock ACME; Zero price'],
        ], $this->droppedRowsOf($import));

        // 4. The same result through the API.
        $summary = $this->get('/api/imports/'.$this->importId);
        $this->assertSame('completed', $summary['status']);
        $this->assertSame(6, $summary['totalProducts']);
        $this->assertSame(4, $summary['importedCount']);
        $this->assertSame(2, $summary['droppedCount']);
        $this->assertNotNull($summary['completedAt']);

        $products = $this->get('/api/imports/'.$this->importId.'/products');
        $this->assertSame(4, $products['total']);
        $this->assertEqualsCanonicalizing(['SKU001', 'SKU003', 'SKU004', 'SKU006'], array_column($products['data'], 'sku'));

        $dropped = $this->get('/api/imports/'.$this->importId.'/dropped');
        $this->assertSame(2, $dropped['total']);
        $this->assertEqualsCanonicalizing(['SKU002', 'SKU005'], array_column($dropped['data'], 'sku'));

        // 5. The dashboard shows the import, and asks for no key.
        $this->client->request('GET', '/dashboard');
        $this->assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString($this->importId, $page);
        $this->assertStringContainsString('completed', $page);
        // A product with its price, which is stored as 8999 cents, and a dropped row.
        $this->assertStringContainsString('Logitech MX Master 3S', $page);
        $this->assertStringContainsString('89.99', $page);
        $this->assertStringContainsString('Out of stock ACME; Zero price', $page);

        // 6. The page of this one import: its products, and behind a link its dropped rows.
        $this->client->request('GET', '/dashboard/imports/'.$this->importId);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Samsung 990 Pro 2TB', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/dashboard/imports/'.$this->importId.'?view=dropped');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Missing required field: name', (string) $this->client->getResponse()->getContent());

        // An import that does not exist has no page.
        $this->client->request('GET', '/dashboard/imports/01a25173-8174-7d90-8bf1-bc3c4720e633');
        $this->assertResponseStatusCodeSame(404);
    }

    // A worker that dies in the middle of an import leaves nothing behind but the count of
    // that try, and the queue hands the message out again. This import has been through
    // that as often as allowed. Its file is fine, so started once more it would complete.
    public function testAnImportWhoseTriesAreUsedUpIsGivenUp(): void
    {
        $import = new Import();
        for ($try = 1; $try <= Import::MAX_ATTEMPTS; ++$try) {
            $import->markProcessing();
        }
        $this->importId = $import->getId()->toRfc4122();

        static::getContainer()->get(FeedStorage::class)->store(dirname(__DIR__, 2).'/data/sample_feed.csv', $import->getId());
        $this->entityManager->persist($import);
        $this->entityManager->flush();

        // The queue hands the message out once more.
        static::getContainer()->get(MessageBusInterface::class)->dispatch(new ProcessImport($this->importId));
        $this->runCommand('messenger:consume', ['receivers' => ['async'], '--limit' => 1, '--time-limit' => 10]);

        $this->entityManager->clear();
        $import = $this->entityManager->find(Import::class, $this->importId);

        $this->assertNotNull($import);
        $this->assertSame(ImportStatus::Failed, $import->getStatus());
        // It was not started a fifth time, and nothing of its file was saved.
        $this->assertSame(Import::MAX_ATTEMPTS, $import->getAttempts());
        $this->assertSame(0, $this->entityManager->getRepository(Product::class)->count([]));
        $this->assertSame(0, $this->entityManager->getRepository(DroppedProduct::class)->count([]));
    }

    // A line whose cells do not line up with the column names is stored as a dropped row.
    // Its values are never read as if they stood in the right columns.
    public function testARowWithTheWrongNumberOfCellsIsStoredAsADroppedRow(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'feed');
        file_put_contents($path, implode("\n", [
            'sku,name,brand,price,stock,supplier_category,description',
            'SKU001,Mouse,logitech,19.99,5,peripherals/mice,Seven cells as there should be',
            // The price is written as 19,99 without quotes, which makes eight cells. Read as
            // values, this row would be a product with the price 19.00 and a stock of 99.
            'SKU002,Mouse,logitech,19,99,5,peripherals/mice,One cell too many',
            // Four cells. Filled up with empty values, the stock would be stored as 0.
            'SKU003,Mouse,logitech,19.99',
        ])."\n");

        try {
            // The upload copies the file, so the throwaway one can go right after it.
            $upload = $this->upload($path);
        } finally {
            unlink($path);
        }

        $this->assertResponseStatusCodeSame(202);
        $this->importId = $upload['id'];

        $this->runCommand('messenger:consume', ['receivers' => ['async'], '--limit' => 1, '--time-limit' => 10]);

        $this->entityManager->clear();
        $import = $this->entityManager->find(Import::class, $this->importId);

        $this->assertNotNull($import);
        $this->assertSame(ImportStatus::Completed, $import->getStatus());
        $this->assertSame(3, $import->getTotalProducts());
        $this->assertSame(1, $import->getImportedCount());
        $this->assertSame(2, $import->getDroppedCount());

        // Only the row that fits became a product.
        $this->assertSame([
            ['SKU001', 'Mouse', 'LOGITECH', 1999, 5, 'Input Devices'],
        ], $this->productsOf($import));

        $this->assertSame([
            ['SKU002', 'Wrong number of columns'],
            ['SKU003', 'Wrong number of columns'],
        ], $this->droppedRowsOf($import));

        // The original row keeps every cell, the one too many under a name of its own.
        $tooMany = $this->entityManager->getRepository(DroppedProduct::class)->findOneBy(['sku' => 'SKU002']);
        $this->assertNotNull($tooMany);
        $this->assertSame('One cell too many', $tooMany->getOriginalData()['column 8']);
        $this->assertSame('19', $tooMany->getOriginalData()['price']);
    }

    /**
     * Runs a console command inside the application that this test started.
     *
     * @param array<string, mixed> $input the arguments and options of the command
     */
    private function runCommand(string $name, array $input = []): void
    {
        $tester = new CommandTester($this->console->find($name));

        // Not interactive: a command that would ask "are you sure?" does not ask.
        $tester->execute($input, ['interactive' => false]);

        // Should the command fail, what it printed is shown as the reason.
        $tester->assertCommandIsSuccessful($tester->getDisplay());
    }

    /**
     * @return array<string, mixed> the JSON answer of the upload
     */
    private function upload(string $path): array
    {
        // The last argument says that this is a test: the file did not come in over HTTP.
        $file = new UploadedFile($path, basename($path), 'text/csv', null, true);

        $this->client->request('POST', '/api/imports', files: ['file' => $file], server: ['HTTP_X_API_KEY' => self::API_KEY]);

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed> the JSON answer of a GET request with the key
     */
    private function get(string $address): array
    {
        $this->client->request('GET', $address, server: ['HTTP_X_API_KEY' => self::API_KEY]);

        $this->assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<array{string, string, string, int, int, string}>
     */
    private function productsOf(Import $import): array
    {
        $products = $this->entityManager->getRepository(Product::class)->findBy(['import' => $import], ['sku' => 'ASC']);

        return array_map(static fn (Product $product): array => [
            $product->getSku(),
            $product->getName(),
            $product->getBrand(),
            $product->getPrice(),
            $product->getStock(),
            $product->getCategory(),
        ], $products);
    }

    /**
     * @return list<array{string|null, string}>
     */
    private function droppedRowsOf(Import $import): array
    {
        $droppedProducts = $this->entityManager->getRepository(DroppedProduct::class)->findBy(['import' => $import], ['sku' => 'ASC']);

        return array_map(static fn (DroppedProduct $droppedProduct): array => [
            $droppedProduct->getSku(),
            $droppedProduct->getReason(),
        ], $droppedProducts);
    }
}
