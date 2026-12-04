<?php declare(strict_types=1);

namespace Bench\Support;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use STDW\Pdo\ConnectionRegistry;

final class SqliteFixture
{
    public function __construct(
        public readonly string $dir,
    ) { }


    public static function create(): self
    {
        ConnectionRegistry::reset();
        $dir = sys_get_temp_dir() . '/stougeiro_pdo_bench_' . uniqid('', true);
        mkdir($dir, 0700, true);

        ConnectionRegistry::configure([
            'default' => [
                'driver' => 'sqlite',
                'database' => $dir . '/bench.sqlite',
            ],
        ]);

        ConnectionRegistry::get()->execute(
            'CREATE TABLE users ('
            . 'id INTEGER PRIMARY KEY AUTOINCREMENT, '
            . 'name TEXT NOT NULL, '
            . 'age INTEGER NULL, '
            . 'active INTEGER NOT NULL DEFAULT 1'
            . ')'
        );

        return new self($dir);
    }

    public function seed(int $count): void
    {
        $user = new BenchUser();

        for ($i = 0; $i < $count; $i++) {
            $user->create([
                'name' => "User {$i}",
                'age' => 18 + ($i % 50),
                'active' => $i % 2,
            ]);
        }
    }

    public function cleanup(): void
    {
        ConnectionRegistry::reset();

        if ( ! is_dir($this->dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->dir);
    }
}
