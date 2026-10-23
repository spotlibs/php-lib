<?php

declare(strict_types=1);

namespace Tests\Libraries\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage as LaravelStorage;
use Laravel\Lumen\Testing\TestCase;
use Spotlibs\PhpLib\Exceptions\RuntimeException;
use Spotlibs\PhpLib\Libraries\Storage\Drivers\NfsDriver;
use Spotlibs\PhpLib\Libraries\Storage\Storage;
use Spotlibs\PhpLib\Libraries\Storage\StorageResult;
use Mockery;

class StorageTest extends TestCase
{
    use \Tests\RestoresHandlers;

    public function createApplication()
    {
        return require __DIR__.'/../../../bootstrap/app.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        putenv('DEFAULT_DRIVER_STORAGE=' . Storage::MINIO);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function testUploadExplicitDriver(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        $diskMock->shouldReceive('put')->once()->andReturn(true);

        $fileMock = Mockery::mock(UploadedFile::class);
        $fileMock->shouldReceive('getClientOriginalName')->andReturn('test.txt');
        $fileMock->shouldReceive('getContent')->andReturn('content');

        $storage = new Storage();
        $result = $storage->driver(Storage::MINIO)->upload($fileMock, '/tmp');
        $this->assertEquals(Storage::MINIO, $result->driver);
    }

    public function testUploadExplicitDriverWithFilenameOverride(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        $diskMock->shouldReceive('put')->once()->andReturn(true);

        $fileMock = Mockery::mock(UploadedFile::class);
        $fileMock->shouldReceive('getClientOriginalName')->andReturn('test.txt');
        $fileMock->shouldReceive('getContent')->andReturn('content');

        $storage = new Storage();
        $result = $storage->driver(Storage::MINIO)->upload($fileMock, '/tmp', 'custom.txt');
        $this->assertEquals(Storage::MINIO, $result->driver);
    }

    public function testUploadAutoDetectFails(): void
    {
        $storage = new Storage();
        $fileMock = Mockery::mock(UploadedFile::class);

        $this->expectException(RuntimeException::class);
        $storage->autoDetect()->upload($fileMock, '/tmp');
    }

    public function testExistsAutoDetect(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        LaravelStorage::shouldReceive('disk')->with('minio_brimen')->andReturn($diskMock);
        $diskMock->shouldReceive('exists')->with('test.txt')->andReturn(true);

        $storage = new Storage();
        $this->assertTrue($storage->autoDetect()->exists('test.txt'));
    }

    public function testExistsAutoDetectUsesNfsPathHint(): void
    {
        $path = sys_get_temp_dir() . '/nFs_' . uniqid('', true) . '/test.txt';
        mkdir(dirname($path), 0755, true);
        file_put_contents($path, 'content');
        LaravelStorage::shouldReceive('disk')->never();

        try {
            $storage = new Storage();
            $this->assertTrue($storage->autoDetect()->exists($path));
        } finally {
            unlink($path);
            rmdir(dirname($path));
        }
    }

    public function testAllFilesUsesNfsFolderPathHint(): void
    {
        $directory = sys_get_temp_dir() . '/nFs_' . uniqid('', true);
        $path = $directory . '/test.txt';
        mkdir($directory, 0755, true);
        file_put_contents($path, 'content');
        LaravelStorage::shouldReceive('disk')->never();

        try {
            $storage = new Storage();
            $this->assertCount(1, $storage->allFiles($directory));
        } finally {
            unlink($path);
            rmdir($directory);
        }
    }

    public function testExistsAutoDetectUsesMinioPathHintCaseInsensitively(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->once()->andReturn($diskMock);
        LaravelStorage::shouldReceive('disk')->with('minio_brimen')->never();
        $diskMock->shouldReceive('exists')->with('folder/MiNiO/file.txt')->once()->andReturn(true);

        $storage = new Storage();
        $this->assertTrue($storage->autoDetect()->exists('folder/MiNiO/file.txt'));
    }

    public function testExistsAutoDetectUsesMinioBrimenPathHint(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->never();
        LaravelStorage::shouldReceive('disk')->with('minio_brimen')->once()->andReturn($diskMock);
        $diskMock->shouldReceive('exists')->with('folder/MINIO_BRIMEN/file.txt')->once()->andReturn(true);

        $storage = new Storage();
        $this->assertTrue($storage->autoDetect()->exists('folder/MINIO_BRIMEN/file.txt'));
    }

    public function testDeleteAllowed(): void
    {
        putenv('ALLOW_DELETE_STORAGE_SPOTLIB=true');
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        $diskMock->shouldReceive('delete')->with('test.txt')->once()->andReturn(true);

        $storage = new Storage();
        $storage->driver(Storage::MINIO)->delete('test.txt');
        $this->assertTrue(true);
    }

    public function testDeleteDisallowed(): void
    {
        putenv('ALLOW_DELETE_STORAGE_SPOTLIB=false');
        $storage = new Storage();
        $this->expectException(RuntimeException::class);
        $storage->driver(Storage::MINIO)->delete('test.txt');
    }

    public function testCopySameDriver(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        $diskMock->shouldReceive('copy')->with('a.txt', 'b.txt')->once()->andReturn(true);

        $storage = new Storage();
        $result = $storage->driver(Storage::MINIO)->copy('a.txt', 'b.txt');
        $this->assertEquals('b.txt', $result->pathFile);
    }

    public function testCopyCrossDriver(): void
    {
        $diskMock1 = Mockery::mock();
        $diskMock2 = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock1);
        LaravelStorage::shouldReceive('disk')->with('minio_brimen')->andReturn($diskMock2);
        
        $stream = fopen('php://memory', 'r');
        $diskMock1->shouldReceive('readStream')->with('a.txt')->once()->andReturn($stream);
        $diskMock2->shouldReceive('writeStream')->with('b.txt', $stream)->once()->andReturn(true);

        $storage = new Storage();
        $result = $storage->fromDriver(Storage::MINIO)->toDriver(Storage::MINIO_BRIMEN)->copy('a.txt', 'b.txt');
        $this->assertEquals('b.txt', $result->pathFile);
    }

    public function testMoveSameDriver(): void
    {
        $diskMock = Mockery::mock();
        LaravelStorage::shouldReceive('disk')->with('minio')->andReturn($diskMock);
        $diskMock->shouldReceive('move')->with('a.txt', 'b.txt')->once()->andReturn(true);

        $storage = new Storage();
        $result = $storage->driver(Storage::MINIO)->move('a.txt', 'b.txt');
        $this->assertEquals('b.txt', $result->pathFile);
    }

    public function testBuildZipAlwaysWritesToNfsSecurelinkFolder(): void
    {
        putenv('APP_URL=http://host');
        $_ENV['APP_URL'] = 'http://host';
        $srcFile = sys_get_temp_dir() . '/src_' . uniqid('', true) . '.txt';
        file_put_contents($srcFile, 'hello');

        $storage = new Storage();
        $result = $storage->toDriver(Storage::MINIO)->buildZip(
            [['path_file' => $srcFile, 'driver' => Storage::NFS, 'zip_path' => 'a.txt']],
            'some/other/dir/prakarsa.zip'
        );

        try {
            $this->assertEquals(Storage::NFS, $result->driver);
            $this->assertStringStartsWith(NfsDriver::SECURELINK_DIR . '/', $result->fullPath);
            $this->assertEquals('prakarsa.zip', $result->pathFile);
            $this->assertFileExists($result->fullPath);
            $this->assertEquals(
                'http://host/securelink/' . basename(dirname($result->fullPath)) . '/prakarsa.zip',
                $result->securelink
            );

            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($result->fullPath) === true);
            $this->assertEquals('hello', $zip->getFromName('a.txt'));
            $zip->close();
        } finally {
            @unlink($srcFile);
            @unlink($result->fullPath);
            @rmdir(dirname($result->fullPath));
        }
    }

    public function testBuildZipRejectsEmptySourceFiles(): void
    {
        $this->expectException(RuntimeException::class);

        (new Storage())->buildZip([], 'prakarsa.zip');
    }
}
