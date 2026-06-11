<?php
/**
 * CQRS — Ejercicio resuelto
 *
 * Se implementa un CommandBus genérico con:
 *   - register(string $commandClass, callable $handler)
 *   - dispatch(object $command) → encuentra handler por clase
 *   - Excepción si no hay handler registrado
 *   - CreateProductCommand y UpdateProductCommand con sus handlers
 */

// ══════════════════════════════════════════
//  ENTIDADES Y EXCEPCIONES
// ══════════════════════════════════════════

class Product
{
    public function __construct(
        public string $id,
        public string $name,
        public float  $price
    ) {}
}

class HandlerNotFoundException extends RuntimeException {}
class ValidationException     extends RuntimeException {}
class ProductNotFoundException extends RuntimeException {}

// ══════════════════════════════════════════
//  BASE DE DATOS SIMULADA (Write DB)
// ══════════════════════════════════════════

/** Simula la base de datos de escritura (Write DB) */
class WriteDatabase
{
    private static array $products = [];

    public function save(Product $product): void
    {
        self::$products[$product->id] = $product;
    }

    public function findById(string $id): ?Product
    {
        return self::$products[$id] ?? null;
    }

    public function all(): array
    {
        return array_values(self::$products);
    }
}

/** Simula la base de datos de lectura (Read DB / vista desnormalizada) */
class ReadDatabase
{
    private WriteDatabase $writeDb;

    public function __construct(WriteDatabase $writeDb)
    {
        // En prod: sincronización async via eventos
        // Aquí: acceso directo para simplificar
        $this->writeDb = $writeDb;
    }

    public function queryAll(int $limit = 20): array
    {
        $products = array_slice($this->writeDb->all(), 0, $limit);
        return array_map(fn(Product $p) => [
            'id'    => $p->id,
            'name'  => $p->name,
            'price' => number_format($p->price, 2),
        ], $products);
    }
}

// ══════════════════════════════════════════
//  BUS DE EVENTOS (para publicar tras commands)
// ══════════════════════════════════════════

class EventBus
{
    private array $listeners = [];

    public function subscribe(string $event, callable $handler): void
    {
        $this->listeners[$event][] = $handler;
    }

    public function publish(string $event, array $payload): void
    {
        foreach ($this->listeners[$event] ?? [] as $handler) {
            $handler($payload);
        }
    }
}

// ══════════════════════════════════════════
//  COMMAND SIDE — Commands
// ══════════════════════════════════════════

class CreateProductCommand
{
    public function __construct(
        public readonly string $name,
        public readonly float  $price
    ) {}
}

class UpdateProductCommand
{
    public function __construct(
        public readonly string  $id,
        public readonly ?string $name  = null,
        public readonly ?float  $price = null
    ) {}
}

// ══════════════════════════════════════════
//  COMMAND SIDE — Handlers
// ══════════════════════════════════════════

class CreateProductHandler
{
    public function __construct(
        private WriteDatabase $db,
        private EventBus      $bus
    ) {}

    public function handle(CreateProductCommand $cmd): Product
    {
        if (trim($cmd->name) === '') {
            throw new ValidationException('El nombre no puede estar vacío.');
        }
        if ($cmd->price <= 0) {
            throw new ValidationException('El precio debe ser mayor a 0.');
        }

        $product = new Product(uniqid('prod_'), $cmd->name, $cmd->price);
        $this->db->save($product);

        // Publicar evento para que el Read DB pueda sincronizarse
        $this->bus->publish('product.created', [
            'id'    => $product->id,
            'name'  => $product->name,
            'price' => $product->price,
        ]);

        return $product;
    }
}

class UpdateProductHandler
{
    public function __construct(
        private WriteDatabase $db,
        private EventBus      $bus
    ) {}

    public function handle(UpdateProductCommand $cmd): Product
    {
        $product = $this->db->findById($cmd->id);

        if ($product === null) {
            throw new ProductNotFoundException("Producto '{$cmd->id}' no encontrado.");
        }

        if ($cmd->name !== null) {
            if (trim($cmd->name) === '') {
                throw new ValidationException('El nombre no puede estar vacío.');
            }
            $product->name = $cmd->name;
        }

        if ($cmd->price !== null) {
            if ($cmd->price <= 0) {
                throw new ValidationException('El precio debe ser mayor a 0.');
            }
            $product->price = $cmd->price;
        }

        $this->db->save($product);

        $this->bus->publish('product.updated', [
            'id'    => $product->id,
            'name'  => $product->name,
            'price' => $product->price,
        ]);

        return $product;
    }
}

// ══════════════════════════════════════════
//  QUERY SIDE — Queries y Handlers
// ══════════════════════════════════════════

class GetProductsQuery
{
    public function __construct(public readonly int $limit = 20) {}
}

class GetProductsHandler
{
    public function __construct(private ReadDatabase $db) {}

    public function handle(GetProductsQuery $query): array
    {
        return $this->db->queryAll($query->limit);
    }
}

// ══════════════════════════════════════════
//  COMMAND BUS GENÉRICO
// ══════════════════════════════════════════

/**
 * Bus genérico que despacha Commands a sus handlers.
 *
 * Uso:
 *   $bus->register(CreateProductCommand::class, fn($cmd) => $handler->handle($cmd));
 *   $result = $bus->dispatch(new CreateProductCommand('Laptop', 999));
 */
class CommandBus
{
    /** @var array<string, callable> Mapa clase → handler */
    private array $handlers = [];

    /**
     * Registra un handler para un tipo de comando.
     *
     * @param string   $commandClass Nombre completo de la clase del comando
     * @param callable $handler      Callable que recibe el comando y lo procesa
     */
    public function register(string $commandClass, callable $handler): void
    {
        $this->handlers[$commandClass] = $handler;
    }

    /**
     * Despacha un comando al handler correspondiente.
     *
     * @param object $command Instancia del comando a despachar
     * @return mixed          Lo que devuelva el handler
     * @throws HandlerNotFoundException Si no hay handler registrado
     */
    public function dispatch(object $command): mixed
    {
        $class = get_class($command);

        if (!isset($this->handlers[$class])) {
            throw new HandlerNotFoundException(
                "No hay handler registrado para el comando '$class'."
            );
        }

        return ($this->handlers[$class])($command);
    }
}

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════

// Infraestructura
$writeDb  = new WriteDatabase();
$readDb   = new ReadDatabase($writeDb);
$eventBus = new EventBus();

// Listener de eventos (simulando sincronización Read DB)
$eventBus->subscribe('product.created', function (array $p) {
    echo "  [EVENT] product.created → '{$p['name']}' sincronizado en Read DB\n";
});
$eventBus->subscribe('product.updated', function (array $p) {
    echo "  [EVENT] product.updated → '{$p['name']}' actualizado en Read DB\n";
});

// Handlers
$createHandler   = new CreateProductHandler($writeDb, $eventBus);
$updateHandler   = new UpdateProductHandler($writeDb, $eventBus);
$getHandler      = new GetProductsHandler($readDb);

// Registrar en el CommandBus
$commandBus = new CommandBus();
$commandBus->register(CreateProductCommand::class, fn($cmd) => $createHandler->handle($cmd));
$commandBus->register(UpdateProductCommand::class, fn($cmd) => $updateHandler->handle($cmd));
$commandBus->register(GetProductsQuery::class,     fn($cmd) => $getHandler->handle($cmd));

echo "====================================\n";
echo " Crear productos (WRITE side)\n";
echo "====================================\n";

$p1 = $commandBus->dispatch(new CreateProductCommand('Laptop',   1500.00));
echo "  Creado: {$p1->id} | {$p1->name} | \${$p1->price}\n";

$p2 = $commandBus->dispatch(new CreateProductCommand('Mouse',      25.50));
echo "  Creado: {$p2->id} | {$p2->name} | \${$p2->price}\n";

$p3 = $commandBus->dispatch(new CreateProductCommand('Monitor',   350.00));
echo "  Creado: {$p3->id} | {$p3->name} | \${$p3->price}\n";

echo "\n====================================\n";
echo " Leer productos (READ side)\n";
echo "====================================\n";
$products = $commandBus->dispatch(new GetProductsQuery(10));
foreach ($products as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n====================================\n";
echo " Actualizar un producto\n";
echo "====================================\n";
$updated = $commandBus->dispatch(new UpdateProductCommand($p1->id, 'Laptop Pro', 1799.00));
echo "  Actualizado: {$updated->name} | \${$updated->price}\n";

echo "\n====================================\n";
echo " Leer después del update\n";
echo "====================================\n";
$products = $commandBus->dispatch(new GetProductsQuery());
foreach ($products as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\n====================================\n";
echo " Validaciones\n";
echo "====================================\n";
try {
    $commandBus->dispatch(new CreateProductCommand('', 100));
} catch (ValidationException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

try {
    $commandBus->dispatch(new CreateProductCommand('Teclado', -10));
} catch (ValidationException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

try {
    $commandBus->dispatch(new UpdateProductCommand('id-inexistente', 'Test'));
} catch (ProductNotFoundException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

echo "\n====================================\n";
echo " Comando sin handler registrado\n";
echo "====================================\n";
class DeleteProductCommand { public function __construct(public string $id) {} }
try {
    $commandBus->dispatch(new DeleteProductCommand('xyz'));
} catch (HandlerNotFoundException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

echo "\nFIN DE LA DEMO\n";
