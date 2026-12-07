<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Import\FeedStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Exception\FileNotFoundException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

final class FeedStorageTest extends TestCase
{
    private Filesystem $filesystem;

    // A folder of its own for every test, removed again in tearDown().
    private string $directory;

    private FeedStorage $storage;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->directory = sys_get_temp_dir().'/feed-storage-test-'.bin2hex(random_bytes(4));
        // The uploads folder does not exist yet. The storage has to create it.
        $this->storage = new FeedStorage($this->filesystem, $this->directory.'/uploads');
    }

    protected function tearDown(): void
    {
        $this->filesystem->remove($this->directory);
    }

    public function testTheFileIsStoredUnderTheIdOfTheImport(): void
    {
        $importId = Uuid::fromString('01a25034-d208-76aa-9bf3-1618e4211e58');

        $this->storage->store(dirname(__DIR__, 3).'/data/sample_feed.csv', $importId);

        $this->assertSame(
            $this->directory.'/uploads/01a25034-d208-76aa-9bf3-1618e4211e58.csv',
            $this->storage->pathFor($importId),
        );
        $this->assertFileEquals(dirname(__DIR__, 3).'/data/sample_feed.csv', $this->storage->pathFor($importId));
    }

    public function testEveryImportGetsAFileOfItsOwn(): void
    {
        $first = Uuid::v7();
        $second = Uuid::v7();

        $this->storage->store(dirname(__DIR__, 3).'/data/sample_feed.csv', $first);
        $this->storage->store(dirname(__DIR__, 3).'/data/sample_feed.csv', $second);

        $this->assertFileExists($this->storage->pathFor($first));
        $this->assertFileExists($this->storage->pathFor($second));
        $this->assertNotSame($this->storage->pathFor($first), $this->storage->pathFor($second));
    }

    public function testAFileThatDoesNotExistCannotBeStored(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->storage->store('/no/such/file.csv', Uuid::v7());
    }
}
