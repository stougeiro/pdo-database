<?php declare(strict_types=1);

use Bench\Support\BenchUser;
use Bench\Support\SqliteFixture;
use STDW\Bench\Scenario;
use STDW\Contract\Pdo\Statement\Type\StatementKind;
use STDW\Pdo\Connection\PdoConnection;
use STDW\Pdo\ConnectionRegistry;
use STDW\Pdo\Config\SqliteConfig;
use STDW\Pdo\Dialect\SqliteDialect;
use STDW\Pdo\Driver\Compiler;
use STDW\Pdo\QueryTree\QueryTreeBuilder;
use STDW\Pdo\Statement\Statement;

$compiler = new Compiler(new SqliteDialect());
$select = new Statement(
    StatementKind::Select,
    'users',
    QueryTreeBuilder::query(
        filter: ['active' => 1, 'age gte' => 18],
        order: ['name' => 'asc'],
        pagination: ['limit' => 20],
    ),
);
$insert = new Statement(
    StatementKind::Insert,
    'users',
    data: [
        'name' => STDW\Pdo\Param\Param::str('Ada'),
        'age' => STDW\Pdo\Param\Param::int(36),
    ],
    returning: ['id'],
);

return [
    'compile.select' => Scenario::make(
        iterations: 10_000,
        run: static fn (mixed $state, int $i): mixed => $compiler->compile($select),
    ),
    'compile.insert' => Scenario::make(
        iterations: 10_000,
        run: static fn (mixed $state, int $i): mixed => $compiler->compile($insert),
    ),
    'query_tree.complex_filter' => Scenario::make(
        iterations: 10_000,
        run: static fn (mixed $state, int $i): mixed => QueryTreeBuilder::query(filter: [
            ['active' => 1],
            'AND',
            ['age between' => [18, 65]],
            'AND',
            [['role in' => ['admin', 'editor']], 'OR', ['name ilike' => 'a%']],
        ]),
    ),
    'query_tree.order_pagination' => Scenario::make(
        iterations: 10_000,
        run: static fn (mixed $state, int $i): mixed => QueryTreeBuilder::query(
            order: ['name desc', 'created_at asc'],
            pagination: ['limit' => 25, 'offset' => 100],
        ),
    ),
    'sqlite.connect' => Scenario::make(
        iterations: 100,
        samples: 3,
        setup: static fn (): SqliteFixture => SqliteFixture::create(),
        run: static function (SqliteFixture $fixture, int $i): void {
            ConnectionRegistry::reset();
            $connection = new PdoConnection(SqliteConfig::from([
                'database' => $fixture->dir . '/connection.sqlite',
            ]));
            $connection->connect();
            $connection->disconnect();
        },
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
    'sqlite.transaction' => Scenario::make(
        iterations: 10_000,
        setup: static fn (): SqliteFixture => SqliteFixture::create(),
        run: static function (SqliteFixture $fixture, int $i): void {
            $connection = ConnectionRegistry::get();
            $connection->begin();
            $connection->commit();
        },
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
    'sqlite.crud.create' => Scenario::make(
        iterations: 1000,
        setup: static fn (): SqliteFixture => SqliteFixture::create(),
        run: static function (SqliteFixture $fixture, int $i): mixed {
            return (new BenchUser())->create([
                'name' => "User {$i}",
                'age' => 18 + ($i % 50),
                'active' => $i % 2,
            ]);
        },
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
    'sqlite.crud.read' => Scenario::make(
        iterations: 1000,
        setup: static function (): SqliteFixture {
            $fixture = SqliteFixture::create();
            $fixture->seed(1000);

            return $fixture;
        },
        run: static fn (SqliteFixture $fixture, int $i): mixed => (new BenchUser())->read(['id' => ($i % 1000) + 1]),
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
    'sqlite.crud.list' => Scenario::make(
        iterations: 1000,
        setup: static function (): SqliteFixture {
            $fixture = SqliteFixture::create();
            $fixture->seed(1000);

            return $fixture;
        },
        run: static fn (SqliteFixture $fixture, int $i): mixed => (new BenchUser())->list(
            filter: ['age gte' => 30],
            order: ['age' => 'desc'],
            pagination: ['limit' => 20],
        ),
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
    'driver.translate' => Scenario::make(
        iterations: 1000,
        setup: static function (): SqliteFixture {
            $fixture = SqliteFixture::create();
            $fixture->seed(100);

            return $fixture;
        },
        run: static fn (SqliteFixture $fixture, int $i): mixed => ConnectionRegistry::resolve()->translate(
            new Statement(
                StatementKind::Select,
                'users',
                QueryTreeBuilder::query(filter: ['active' => 1], pagination: ['limit' => 20]),
            ),
        ),
        teardown: static function (SqliteFixture $fixture): void {
            $fixture->cleanup();
        },
    ),
];
