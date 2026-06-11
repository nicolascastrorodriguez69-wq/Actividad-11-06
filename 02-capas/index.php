<?php
/**
 * ARQUITECTURA EN CAPAS — Ejercicio resuelto
 *
 * Se implementa el CRUD de Productos con las 4 capas:
 *   Dominio       → Product (entidad)
 *   Infraestructura → ProductRepository (acceso a datos)
 *   Aplicación    → CreateProductUseCase
 *   Presentación  → ProductController
 *
 * PREGUNTA: ¿Qué cambiaría si necesitas guardar en un archivo
 *           en vez de una DB?
 * RESPUESTA: Solo cambia la clase ProductRepository (capa de
 *   Infraestructura). Las capas superiores (Aplicación y
 *   Presentación) no se tocan porque dependen de la abstracción
 *   del repositorio, no de la implementación concreta.
 *   Esto demuestra el principio de inversión de dependencias.
 */

// ══════════════════════════════════════════
//  CAPA DE DOMINIO — Entidad Product
// ══════════════════════════════════════════

class Product
{
    public function __construct(
        public readonly int    $id,
        public readonly string $name,
        public readonly float  $price
    ) {}
}

// Excepción de dominio
class NotFoundException extends RuntimeException {}
class ValidationException extends RuntimeException {}

// ══════════════════════════════════════════
//  CAPA DE INFRAESTRUCTURA — Repositorio
// ══════════════════════════════════════════

/**
 * Simula persistencia en memoria (reemplaza a una DB real).
 * RESPUESTA a la pregunta: para guardar en archivo, solo se
 * crearía FileProductRepository que lee/escribe JSON/CSV;
 * el resto del código no cambia.
 */
class ProductRepository
{
    /** @var Product[] */
    private array $store  = [];
    private int   $nextId = 1;

    /** Devuelve todos los productos. */
    public function findAll(): array
    {
        return array_values($this->store);
    }

    /** Busca por ID o lanza excepción. */
    public function findById(int $id): Product
    {
        if (!isset($this->store[$id])) {
            throw new NotFoundException("Producto con ID $id no encontrado.");
        }
        return $this->store[$id];
    }

    /**
     * Guarda un producto nuevo (sin ID) o actualiza uno existente.
     * Devuelve el producto con su ID asignado.
     */
    public function save(Product $product): Product
    {
        // Si viene sin ID (id = 0) asignamos uno nuevo
        if ($product->id === 0) {
            $product = new Product($this->nextId++, $product->name, $product->price);
        }
        $this->store[$product->id] = $product;
        return $product;
    }
}

// ══════════════════════════════════════════
//  CAPA DE APLICACIÓN — Use Cases
// ══════════════════════════════════════════

/** Crear un producto con validación de precio > 0. */
class CreateProductUseCase
{
    public function __construct(private ProductRepository $repo) {}

    public function execute(string $name, float $price): Product
    {
        if (trim($name) === '') {
            throw new ValidationException('El nombre del producto no puede estar vacío.');
        }
        if ($price <= 0) {
            throw new ValidationException('El precio debe ser mayor a 0.');
        }

        $product = new Product(0, $name, $price);   // ID=0 → el repo asigna uno
        return $this->repo->save($product);
    }
}

/** Listar todos los productos. */
class ListProductsUseCase
{
    public function __construct(private ProductRepository $repo) {}

    public function execute(): array
    {
        return $this->repo->findAll();
    }
}

// ══════════════════════════════════════════
//  CAPA DE PRESENTACIÓN — Controller
// ══════════════════════════════════════════

class ProductController
{
    private ProductRepository   $repo;
    private CreateProductUseCase $createUseCase;
    private ListProductsUseCase  $listUseCase;

    public function __construct()
    {
        $this->repo          = new ProductRepository();
        $this->createUseCase = new CreateProductUseCase($this->repo);
        $this->listUseCase   = new ListProductsUseCase($this->repo);
    }

    /**
     * Guarda un producto nuevo.
     * $data = ['name' => string, 'price' => float]
     */
    public function store(array $data): array
    {
        try {
            $product = $this->createUseCase->execute(
                $data['name']  ?? '',
                (float)($data['price'] ?? 0)
            );
            return [
                'success' => true,
                'data'    => ['id' => $product->id, 'name' => $product->name, 'price' => $product->price],
            ];
        } catch (ValidationException $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /** Lista todos los productos como arrays simples. */
    public function index(): array
    {
        return array_map(
            fn(Product $p) => ['id' => $p->id, 'name' => $p->name, 'price' => $p->price],
            $this->listUseCase->execute()
        );
    }
}

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════
$controller = new ProductController();

echo "=== Crear productos ===\n";

$result = $controller->store(['name' => 'Laptop', 'price' => 1500.00]);
echo $result['success']
    ? "  Creado: ID={$result['data']['id']} | {$result['data']['name']} | \${$result['data']['price']}\n"
    : "  ERROR: {$result['error']}\n";

$result = $controller->store(['name' => 'Mouse', 'price' => 25.50]);
echo $result['success']
    ? "  Creado: ID={$result['data']['id']} | {$result['data']['name']} | \${$result['data']['price']}\n"
    : "  ERROR: {$result['error']}\n";

echo "\n=== Probar validaciones ===\n";

$result = $controller->store(['name' => 'Producto gratis', 'price' => 0]);
echo "  Precio=0  → " . ($result['error'] ?? 'OK') . "\n";

$result = $controller->store(['name' => '', 'price' => 10]);
echo "  Nombre vacío → " . ($result['error'] ?? 'OK') . "\n";

$result = $controller->store(['name' => 'Negativo', 'price' => -5]);
echo "  Precio=-5 → " . ($result['error'] ?? 'OK') . "\n";

echo "\n=== Listar todos ===\n";
foreach ($controller->index() as $p) {
    echo "  [{$p['id']}] {$p['name']} — \${$p['price']}\n";
}

echo "\nFIN DE LA DEMO\n";
