<?php
/**
 * ARQUITECTURA MONOLÍTICA — Ejercicio resuelto
 * 
 * Se extiende el BlogApp con:
 *  - createPost(string $title, string $body)
 *  - deletePost(int $id)
 *  - Validación: título no vacío y < 100 caracteres
 *
 * REFLEXIÓN: Si necesitas la misma validación en otro módulo
 * (ej. un módulo de Páginas o Comentarios) tendrías que copiar
 * el código de validación en ese módulo, generando duplicación.
 * Eso es el acoplamiento fuerte del monolito: no hay una capa
 * de dominio reutilizable; la lógica queda enterrada en la clase.
 */

class BlogApp
{
    private PDO $db;

    public function __construct()
    {
        // SQLite en memoria para demostración sin servidor
        $this->db = new PDO('sqlite::memory:');
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->initDb();
    }

    // ── Inicializa la base de datos con datos de prueba ────────────────────
    private function initDb(): void
    {
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS posts (
                id     INTEGER PRIMARY KEY AUTOINCREMENT,
                title  TEXT    NOT NULL,
                body   TEXT    NOT NULL,
                status TEXT    NOT NULL DEFAULT 'draft'
            )
        ");

        // Datos de prueba
        $this->db->exec("
            INSERT INTO posts (title, body, status) VALUES
                ('Mi primer post',   'Contenido del primer post.',   'published'),
                ('Borrador privado', 'Esto no se ve aún.',           'draft'),
                ('Segundo publicado','Más contenido público.',       'published')
        ");
    }

    // ── UI: renderiza la lista de posts ───────────────────────────────────
    public function render(array $posts): void
    {
        if (empty($posts)) {
            echo "  (No hay posts publicados)\n";
            return;
        }
        foreach ($posts as $post) {
            echo "  [{$post['id']}] {$post['title']}\n";
            echo "       {$post['body']}\n\n";
        }
    }

    // ── Lógica de negocio: filtrar publicados ─────────────────────────────
    public function getPublishedPosts(): array
    {
        $posts = $this->fetchFromDb();
        return array_filter($posts, fn($p) => $p['status'] === 'published');
    }

    // ── Acceso a datos: leer todos ────────────────────────────────────────
    private function fetchFromDb(): array
    {
        return $this->db->query('SELECT * FROM posts')->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── NUEVO: Validación (privada, reutilizada internamente) ─────────────
    /**
     * Valida el título de un post.
     * REFLEXIÓN: al estar aquí, si otro módulo necesita esta
     * validación, debe copiarla o llamar a BlogApp — acoplamiento.
     *
     * @throws InvalidArgumentException
     */
    private function validateTitle(string $title): void
    {
        if (trim($title) === '') {
            throw new InvalidArgumentException('El título no puede estar vacío.');
        }
        if (strlen($title) >= 100) {
            throw new InvalidArgumentException(
                'El título debe tener menos de 100 caracteres (tiene ' . strlen($title) . ').'
            );
        }
    }

    // ── NUEVO: Crear post ─────────────────────────────────────────────────
    public function createPost(string $title, string $body): int
    {
        $this->validateTitle($title);          // Validación centralizada aquí

        $stmt = $this->db->prepare(
            'INSERT INTO posts (title, body, status) VALUES (:title, :body, :status)'
        );
        $stmt->execute([
            ':title'  => $title,
            ':body'   => $body,
            ':status' => 'published',
        ]);

        return (int) $this->db->lastInsertId();
    }

    // ── NUEVO: Eliminar post ──────────────────────────────────────────────
    public function deletePost(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM posts WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;   // true si se eliminó algo
    }
}

// ═══════════════════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════════════════
$app = new BlogApp();

echo "=== Posts publicados iniciales ===\n";
$app->render($app->getPublishedPosts());

// Crear un post nuevo
echo "--- Creando post nuevo ---\n";
$newId = $app->createPost('Arquitectura Monolítica', 'Todo en un solo artefacto.');
echo "  Post creado con ID: $newId\n\n";

echo "=== Posts tras crear ===\n";
$app->render($app->getPublishedPosts());

// Eliminar el post con ID 1
echo "--- Eliminando post ID=1 ---\n";
$deleted = $app->deletePost(1);
echo $deleted ? "  Post eliminado correctamente.\n\n" : "  No se encontró el post.\n\n";

echo "=== Posts tras eliminar ===\n";
$app->render($app->getPublishedPosts());

// Probar validaciones
echo "--- Probando validaciones ---\n";
try {
    $app->createPost('', 'Sin título');
} catch (InvalidArgumentException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

try {
    $app->createPost(str_repeat('A', 100), 'Título demasiado largo');
} catch (InvalidArgumentException $e) {
    echo "  ERROR (esperado): {$e->getMessage()}\n";
}

echo "\nFIN DE LA DEMO\n";
