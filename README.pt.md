[English](README.md) | [Português](README.pt.md)

![PHP](https://img.shields.io/badge/PHP-%20^8.3-777BB4)
![PHPStan-Level](https://img.shields.io/badge/PHPStan-Level%209-224488)
![Pest-php](https://img.shields.io/badge/Tests-Passed%20with%20Skips-d4a017)
![License](https://img.shields.io/badge/License-MIT-777)

# Database

Um modelo PDO agnóstico de dialeto para SQLite, MySQL, MariaDB e PostgreSQL.

Escreva um modelo e execute contra quatro engines. SQL não é uma coisa única:
SQLite, MySQL, MariaDB e PostgreSQL divergem em quoting, paginação, `LIKE`/`ILIKE`,
ordenação de `NULL` e chaves geradas. Uma representação intermediária neutra
normaliza o que é comum — operadores, valores, ordenação, paginação, agregação —
e o driver decide *como* seu dialeto faz. A divergência fica onde pertence, no
driver, e o modelo nunca ramifica por engine.

O pipeline tem quatro estágios:

```
Config
  │ dsn + chaves
  ▼
Connection
  │ PDO + transações + SQL bruto + bind
  ▼
Driver
  │ IR → SQL (tradutor, delega execução)
  ▼
Model
  │ arrays → IR → Result
```

As responsabilidades são estritamente em camadas: a **Connection** é o único
estágio que toca o handle nativo — ela possui a ligação física, transações, SQL
bruto (`fetch`/`fetchAll`/`execute`) e o bind de todo valor. O **Driver** é um
tradutor puro de IR: renderiza a instrução neutra para SQL através do seu dialeto
e delega a execução à Connection, retornando um resultado bruto neutro. O
**Model** é a ponta que transforma arrays em `ResultInterface` — não expõe driver
nem connection. Tudo é alcançado por um registry estático.

## ✨ Recursos

- **Model na frente, driver como tradutor** — um model é uma subclasse que declara
  sua tabela (e, opcionalmente, a connection e a coluna de chave gerada). CRUD é
  guiado por arrays e sempre retorna `ResultInterface`; o driver de método único
  (`translate(StatementInterface): RawInterface`) é o único colaborador.
- **Registry estático** — uma facade liga o nome da connection a um apelido de
  driver, monta a config correspondente e cacheia uma `Connection` compartilhada
  por nome. Nada conecta até a primeira query; a mesma instância permite que uma
  transação atravesse vários models.
- **IR executável** — um envelope `Statement` (`kind`, `table`, `query`, `data`,
  `returning`, `key`) é validado na construção: um insert não pode carregar
  query, uma escrita precisa de data tipada, update/delete exigem `WHERE` não
  vazio, e `returning` só faz sentido em insert. Uma instrução malformada nunca
  chega à engine.
- **Bruto na superfície, `Param` por baixo** — model e DSL aceitam valores PHP
  crus (strings, ints, floats, `DateTimeInterface`, …) para manter a chamada
  fluida; cada um vira um `Param` tipado antes de sair do model. Um `Statement`
  feito à mão é mais estrito e guarda `Param`s diretamente.
- **DSL declarativa de arrays** — um builder estático baixa filtros (comparação,
  `in`/`not_in`, `between`, `like`/`ilike`, `is_null`/`is_not_null`, `AND`/`OR`/
  `NOT` e grupos aninhados), ordenação, paginação, colunas, `groupBy`, `having` e
  agregados para a árvore neutra, falhando cedo antes da execução.
- **Duas estratégias de paginação** — posicional (`limit`/`offset`) e keyset
  (cursor); cursor nunca combina com offset. Cursors usam `rowid` no SQLite e
  exigem `ORDER BY` explícito onde a engine precisa.
- **Chaves geradas, absorvidas** — um insert retorna o registro armazenado onde a
  engine suporta `RETURNING` (PostgreSQL; SQLite ≥ 3.35 e MariaDB ≥ 10.5), então
  colunas preenchidas pelo banco voltam junto. Onde não suporta (MySQL), o driver
  cai para o last-insert-id nativo e, com `emulateReturning` ligado (padrão), lê
  o registro de volta com um select extra — o chamador sempre vê a mesma forma.
- **SQL bruto na Connection** — quem controla o próprio SQL (joins, `WITH`,
  window functions) usa `fetch`/`fetchAll`/`execute`, cada um vinculando `Param`s
  tipados. O tradutor IR permanece apenas IR.
- **Divergências reais por engine** — quoting/escape de identificadores, `ILIKE`
  (nativo no PostgreSQL, `LOWER() LIKE LOWER(?)` nos demais), `LIMIT` para página
  só com offset, ordenação de `NULL` (nativa ou emulada com `col IS NULL`) e
  estratégia de chave gerada. Uma cláusula que a engine não expressa lança — nunca
  vira resultado vazio.
- **Transações na Connection** — `begin()`/`commit()`/`rollback()`/
  `inTransaction()` vivem na connection, não no model, então uma transação
  atravessa todos os models ligados ao mesmo nome.
- **Segurança por construção** — um valor nunca vira texto SQL. Todo valor é
  vinculado como `Param` tipado através de prepared statement, operadores e
  direções são enums, `LIMIT`/`OFFSET` são inteiros validados e identificadores
  são responsabilidade do dialeto, que **deve escapar** o delimitador de quote.
- **Invariantes de connection não negociáveis** — todo handle novo entra em
  exception error mode e fetch associativo; isso não pode ser desligado por
  config.
- **Config por dialeto, sem defaults silenciosos** — cada engine tem seu value
  object que valida as chaves obrigatórias na construção, então o driver nunca
  recebe uma conexão meio-especificada.

---

## 📦 Instalação

```bash
composer require stougeiro/pdo-database
```

Requer PHP `^8.3` e o driver PDO da engine usada (`pdo_sqlite`, `pdo_mysql`
e/ou `pdo_pgsql`). MariaDB usa `pdo_mysql`.

## 🚀 Uso

### Configurar uma connection

```php
use STDW\Pdo\ConnectionRegistry;

ConnectionRegistry::configure([
    'default' => ['driver' => 'sqlite', 'database' => ':memory:'],
]);
```

Trocar de engine é mudar o apelido e as chaves — nada mais no código muda:

```php
ConnectionRegistry::configure([
    'default' => [
        'driver'   => 'mysql',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'schema'   => 'app',
        'charset'  => 'utf8mb4',
        'username' => 'root',
        'password' => 'secret',
    ],
    'analytics' => [
        'driver'   => 'postgres',
        'host'     => 'db',
        'port'     => 5432,
        'schema'   => 'app',
        'username' => 'postgres',
        'password' => 'secret',
    ],
]);
```

E `mariadb` (mesmas chaves do `mysql`, mas com `RETURNING` nativo no MariaDB
≥ 10.5):

```php
ConnectionRegistry::configure([
    'default' => [
        'driver'   => 'mariadb',
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'schema'   => 'app',
        'charset'  => 'utf8mb4',
        'username' => 'root',
        'password' => 'secret',
    ],
]);
```

Cada connection aceita dois flags opcionais de chave gerada. `supportsReturning`
(padrão `true`) é o switch de maior prioridade, combinado com o dialeto: use
`false` quando o servidor for mais antigo que a cláusula `RETURNING` (MariaDB
< 10.5, SQLite < 3.35). `emulateReturning` (padrão `true`) só é consultado quando
a cláusula nativa está desligada: quando ligado, `create()` retorna o registro
inteiro via select extra; desligue para pular esse select quando só a chave
importa.

### Definir um model

```php
use STDW\Pdo\Model\ModelAbstracted;

final class User extends ModelAbstracted
{
    protected string $table = 'users';
    // protected string $connection = 'default'; // opcional
    // protected string $key = 'id';              // coluna de chave gerada
}
```

### CRUD

```php
$user = new User();

// create: retorna o registro armazenado (com colunas preenchidas pelo banco)
$created = $user->create(['name' => 'Ada', 'age' => 36]);

// read: um registro por filtro (count 1 ou 0)
$row = $user->read(['name' => 'Ada'])->data();

// list: filtro, ordenação e paginação
$users = $user->list(
    filter: ['age gte' => 18],
    order: ['age' => 'desc'],
    pagination: ['limit' => 20],
)->data();

// update / delete sempre exigem filtro; count é a quantidade afetada
$user->update(['active' => 0], ['age lt' => 18]);
$user->delete(['active' => 0]);
```

### Filtros

```php
$user->list(['age between' => [18, 65]]);
$user->list(['role in' => ['admin', 'editor']]);
$user->list(['name ilike' => 'a%']);          // nativo ou emulado por engine
$user->list(['email is_null' => null]);
$user->list([
    ['active' => 1],
    'AND',
    [['role in' => ['admin', 'editor']], 'OR', ['name ilike' => 'a%']],
]);
```

### Paginação

```php
$user->list(pagination: ['limit' => 10, 'offset' => 50]);        // posicional
$user->list(order: ['id' => 'asc'], pagination: ['cursor' => 42, 'limit' => 10]); // keyset
```

### Transações atravessando models

```php
$connection = ConnectionRegistry::get(); // connection compartilhada de 'default'

$connection->begin();

(new User())->create(['name' => 'Ada']);
(new Order())->create(['user_id' => 1, 'total' => 99]);

$connection->commit(); // ou $connection->rollback();
```

### Acesso IR bruto

```php
use STDW\Contract\Pdo\Statement\Type\StatementKind;
use STDW\Pdo\QueryTree\QueryTreeBuilder;
use STDW\Pdo\Statement\Statement;

$raw = ConnectionRegistry::resolve()->translate(new Statement(
    StatementKind::Select,
    'users',
    QueryTreeBuilder::query(
        aggregates: [['alias' => 'total', 'function' => 'count', 'column' => '*']],
        filter: ['active' => 1],
    ),
));

$total = $raw->rows()[0]['total'];
```

### Acesso SQL bruto

Quando o IR não modela o que você precisa, desça para a connection e vincule
seus próprios valores:

```php
$connection = ConnectionRegistry::get();

$rows = $connection->fetchAll(
    'SELECT u.id, COUNT(o.id) AS orders FROM users u '
    . 'LEFT JOIN orders o ON o.user_id = u.id WHERE u.active = ? GROUP BY u.id',
    [Param::int(1)],
);
```

---

## 🔒 Segurança

SQL injection precisa que um valor chegue ao texto SQL. Aqui ele nunca chega: um
valor só existe como bind slot.

Há duas camadas, e ajuda mantê-las separadas.

**Na superfície — valores crus são bem-vindos.** Model e DSL aceitam valores PHP
comuns, então a chamada fica ergonômica:

```php
$user->read(['name' => $name]);

$user->create(['name' => $name, 'age' => $age]);
```

Isso não é um furo. `name` e `age` são convertidos em `Param`s tipados
internamente (`ModelAbstracted::params`, `FilterBuilder::toParam`) *antes* de o
compilador rodar, e um `Param` nunca é concatenado ao statement.

**Na fronteira — tudo é `Param`.** O compilador emite `?` para cada valor e a
Connection vincula posicionalmente via `bindValue($param->value(),
$param->type()->value)` em um prepared statement. As regras:

- **Valores**: sempre vinculados como `Param`s tipados — interpolação nunca ocorre.
- **Identificadores** (tabela, coluna, alias): quoted pelo dialeto, que escapa o
  delimitador; esta é a única fronteira de identificador.
- **`LIMIT`/`OFFSET`**: os únicos valores renderizados como literais, e são
  inteiros não negativos validados.
- **Um `Statement` feito à mão** é ainda mais estrito — guarda `Param`s diretos e
  rejeita dados crus na construção.

Um valor malicioso cru é apenas uma string que é vinculada:

```php
// O valor é armazenado e comparado literalmente; a tabela fica intacta.
$user->create(['name' => "Robert'); DROP TABLE users; --"]);

$user->read(['name' => "Robert'); DROP TABLE users; --"])->data();
// → ['id' => N, 'name' => "Robert'); DROP TABLE users; --"]
```

### Tipagem por propósito

Valores crus são seguros, mas quando o *tipo* importa, diga — isso é precisão,
não proteção:

- `Param::null()` — um `NULL` SQL real, distinto de string vazia.
- `Param::bool(true)` — vinculado como booleano onde a engine distingue.
- `Param::binary($blob)` — vinculado como LOB.
- `Param::int(5)` — fixado como inteiro.

Todo o resto — strings, floats, `DateTimeInterface`, arrays, `Stringable` — é
convertido para o `Param` correto por `Param::from()` quando passado cru.

---

## 🧪 Testes

```bash
composer test             # executa a suíte
composer stan             # PHPStan nível 9
composer test:coverage    # relatório de cobertura (100% das linhas)
composer test:perf        # testes de regressão de performance
composer bench            # benchmark exploratório
```

A suíte é hermética: roda contra SQLite `:memory:` por padrão. Testes que exigem
MySQL, MariaDB ou PostgreSQL reais são **opt-in** — skipam a menos que o ambiente
correspondente seja fornecido, então uma execução normal não precisa de serviço
(MariaDB reusa as variáveis do MySQL):

```bash
PDO_MYSQL_TEST_HOST=127.0.0.1 PDO_MYSQL_TEST_PORT=3306 \
PDO_MYSQL_TEST_DATABASE=test PDO_MYSQL_TEST_USERNAME=root \
PDO_MYSQL_TEST_PASSWORD=secret \
composer test

PDO_PGSQL_TEST_HOST=127.0.0.1 PDO_PGSQL_TEST_PORT=5432 \
PDO_PGSQL_TEST_DATABASE=test PDO_PGSQL_TEST_USERNAME=postgres \
PDO_PGSQL_TEST_PASSWORD=secret \
composer test
```

Por isso o badge de testes lê *Passed with Skips*: os testes de integração são
intencionalmente pulados quando a engine não está disponível.

A alegação de segurança acima não é fé — é testada. Uma suíte CRUD exercita todos
os caminhos de escrita/leitura com payloads de injeção e prova que a tabela
sobrevive e o valor é armazenado literalmente; uma suíte de invariantes do
compilador garante que nenhum valor aparece no SQL gerado (apenas `?`), em todos
os dialetos e operadores.

---

## 🧠 Por quê?

SQL não é uma coisa única. SQLite, MySQL, MariaDB e PostgreSQL divergem em
quoting, paginação, `LIKE`/`ILIKE`, ordenação de `NULL` e chaves geradas. Um model
escrito diretamente contra um dialeto fica preso nele.

Este pacote separa o problema: tipos neutros descrevem *o que* fazer, e cada
dialeto de driver decide *como* sua engine faz. Um model, quatro dialetos — a
divergência fica onde pertence, no driver, e o model permanece agnóstico.

---

## 🤝 Contribuições

Contribuições são bem-vindas.
Fique à vontade para abrir issues ou enviar pull requests.

<br>

[<img src="https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png" width="170"/>](https://www.buymeacoffee.com/stougeiro)
