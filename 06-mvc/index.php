<?php
/**
 * MVC — Ejercicio resuelto
 *
 * CRUD completo de Tareas (TaskModel):
 *   - TaskModel     : almacena tareas con id, title, done
 *   - TaskView      : renderiza lista y formulario de creación
 *   - TaskController: index(), store(), update(), destroy()
 *
 * Validación: el campo 'title' no puede estar vacío (en el controller).
 */

// ══════════════════════════════════════════
//  MODEL
// ══════════════════════════════════════════

class TaskModel
{
    /** @var array[] Almacén en memoria */
    private array $tasks  = [];
    private int   $nextId = 1;

    public function __construct()
    {
        // Datos de prueba iniciales
        $this->tasks = [
            1 => ['id' => 1, 'title' => 'Estudiar arquitectura monolítica', 'done' => true],
            2 => ['id' => 2, 'title' => 'Implementar microservicios',        'done' => false],
            3 => ['id' => 3, 'title' => 'Leer sobre CQRS',                   'done' => false],
        ];
        $this->nextId = 4;
    }

    /** Devuelve todas las tareas. */
    public function all(): array
    {
        return array_values($this->tasks);
    }

    /** Devuelve solo las tareas pendientes. */
    public function pending(): array
    {
        return array_values(array_filter($this->tasks, fn($t) => !$t['done']));
    }

    /** Devuelve solo las tareas completadas. */
    public function completed(): array
    {
        return array_values(array_filter($this->tasks, fn($t) => $t['done']));
    }

    /** Busca una tarea por ID, null si no existe. */
    public function find(int $id): ?array
    {
        return $this->tasks[$id] ?? null;
    }

    /** Crea una tarea nueva y devuelve la tarea con su ID. */
    public function create(string $title): array
    {
        $task = ['id' => $this->nextId, 'title' => $title, 'done' => false];
        $this->tasks[$this->nextId] = $task;
        $this->nextId++;
        return $task;
    }

    /** Actualiza título y/o estado de una tarea. Devuelve false si no existe. */
    public function update(int $id, array $data): bool
    {
        if (!isset($this->tasks[$id])) {
            return false;
        }
        if (isset($data['title'])) {
            $this->tasks[$id]['title'] = $data['title'];
        }
        if (isset($data['done'])) {
            $this->tasks[$id]['done'] = (bool) $data['done'];
        }
        return true;
    }

    /** Elimina una tarea. Devuelve false si no existe. */
    public function delete(int $id): bool
    {
        if (!isset($this->tasks[$id])) {
            return false;
        }
        unset($this->tasks[$id]);
        return true;
    }
}

// ══════════════════════════════════════════
//  VIEW
// ══════════════════════════════════════════

class TaskView
{
    /**
     * Renderiza la lista completa de tareas.
     * Pendientes con ✗, completadas con ✓.
     */
    public function renderList(array $tasks): string
    {
        if (empty($tasks)) {
            return "  (No hay tareas)\n";
        }

        $output = '';
        foreach ($tasks as $task) {
            $icon   = $task['done'] ? '✓' : '✗';
            $estado = $task['done'] ? 'HECHA   ' : 'PENDIENTE';
            $output .= "  [{$task['id']}] $icon [$estado] {$task['title']}\n";
        }
        return $output;
    }

    /**
     * Renderiza el formulario de creación (simula HTML en texto).
     */
    public function renderCreateForm(): string
    {
        return <<<FORM
  ┌─ Formulario: Nueva Tarea ────────────────────┐
  │  Título: [____________________________________]│
  │                                               │
  │  [ Crear Tarea ]                              │
  └───────────────────────────────────────────────┘
FORM;
    }

    /**
     * Renderiza un mensaje de éxito o error.
     */
    public function renderMessage(bool $success, string $message): string
    {
        $prefix = $success ? '✓ OK   ' : '✗ ERROR';
        return "  $prefix: $message\n";
    }
}

// ══════════════════════════════════════════
//  CONTROLLER
// ══════════════════════════════════════════

class TaskController
{
    private TaskModel $model;
    private TaskView  $view;

    public function __construct()
    {
        $this->model = new TaskModel();
        $this->view  = new TaskView();
    }

    /** Lista todas las tareas. */
    public function index(): string
    {
        $tasks = $this->model->all();
        return $this->view->renderList($tasks);
    }

    /**
     * Crea una nueva tarea.
     * Valida que 'title' no esté vacío antes de llamar al modelo.
     *
     * @param array $data ['title' => string]
     */
    public function store(array $data): string
    {
        $title = trim($data['title'] ?? '');

        // ── Validación (en el controller) ──────────────────────────────
        if ($title === '') {
            return $this->view->renderMessage(false, 'El título no puede estar vacío.');
        }

        $task = $this->model->create($title);
        return $this->view->renderMessage(
            true,
            "Tarea #{$task['id']} creada: \"{$task['title']}\""
        );
    }

    /**
     * Actualiza una tarea existente.
     *
     * @param int   $id
     * @param array $data ['title' => string, 'done' => bool]
     */
    public function update(int $id, array $data): string
    {
        // Validar título si se envía
        if (isset($data['title']) && trim($data['title']) === '') {
            return $this->view->renderMessage(false, 'El título no puede estar vacío.');
        }

        $updated = $this->model->update($id, $data);
        return $this->view->renderMessage(
            $updated,
            $updated ? "Tarea #$id actualizada." : "Tarea #$id no encontrada."
        );
    }

    /**
     * Elimina una tarea.
     */
    public function destroy(int $id): string
    {
        $deleted = $this->model->delete($id);
        return $this->view->renderMessage(
            $deleted,
            $deleted ? "Tarea #$id eliminada." : "Tarea #$id no encontrada."
        );
    }

    /** Muestra el formulario de creación. */
    public function create(): string
    {
        return $this->view->renderCreateForm();
    }
}

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════
$controller = new TaskController();

echo "====================================\n";
echo " index() — Lista inicial\n";
echo "====================================\n";
echo $controller->index();

echo "\n====================================\n";
echo " create() — Formulario de creación\n";
echo "====================================\n";
echo $controller->create() . "\n";

echo "\n====================================\n";
echo " store() — Crear tareas\n";
echo "====================================\n";
echo $controller->store(['title' => 'Aprender arquitectura hexagonal']);
echo $controller->store(['title' => 'Preparar el repositorio GitHub']);
echo $controller->store(['title' => '']);       // Debe fallar
echo $controller->store(['title' => '   ']);    // Espacios vacíos — debe fallar

echo "\n====================================\n";
echo " index() — Lista con nuevas tareas\n";
echo "====================================\n";
echo $controller->index();

echo "\n====================================\n";
echo " update() — Marcar tareas como hechas\n";
echo "====================================\n";
echo $controller->update(2, ['done' => true]);     // Marcar ID=2 como hecha
echo $controller->update(3, ['done' => true]);     // Marcar ID=3 como hecha
echo $controller->update(99, ['done' => true]);    // No existe
echo $controller->update(4, ['title' => '']);      // Título vacío

echo "\n====================================\n";
echo " index() — Lista actualizada\n";
echo "====================================\n";
echo $controller->index();

echo "\n====================================\n";
echo " destroy() — Eliminar tarea\n";
echo "====================================\n";
echo $controller->destroy(1);
echo $controller->destroy(99);   // No existe

echo "\n====================================\n";
echo " index() — Lista final\n";
echo "====================================\n";
echo $controller->index();

echo "\nFIN DE LA DEMO\n";
