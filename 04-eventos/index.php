<?php
/**
 * ARQUITECTURA ORIENTADA A EVENTOS — Ejercicio resuelto
 *
 * Se extiende el EventBus con:
 *  - Evento 'user.registered' con 3 listeners
 *  - unsubscribe($event, $handler)
 *  - subscribeOnce($event, $handler)
 */

// ══════════════════════════════════════════
//  EVENT BUS EXTENDIDO
// ══════════════════════════════════════════

class EventBus
{
    /** @var array<string, callable[]> Listeners normales (permanentes) */
    private array $listeners = [];

    /** @var array<string, callable[]> Listeners de un solo disparo */
    private array $onceListeners = [];

    // ── Suscribir listener permanente ─────────────────────────────────────
    public function subscribe(string $event, callable $handler): void
    {
        $this->listeners[$event][] = $handler;
    }

    // ── NUEVO: Suscribir listener de un solo disparo ───────────────────────
    /**
     * El handler se ejecuta la primera vez que el evento se publica
     * y luego se elimina automáticamente.
     */
    public function subscribeOnce(string $event, callable $handler): void
    {
        $this->onceListeners[$event][] = $handler;
    }

    // ── NUEVO: Cancelar suscripción ────────────────────────────────────────
    /**
     * Elimina un handler específico de un evento.
     * Funciona tanto para listeners permanentes como para "once".
     */
    public function unsubscribe(string $event, callable $handler): bool
    {
        $removed = false;

        // Buscar en listeners normales
        if (isset($this->listeners[$event])) {
            $this->listeners[$event] = array_filter(
                $this->listeners[$event],
                fn($h) => $h !== $handler
            );
            $removed = true;
        }

        // Buscar en listeners "once"
        if (isset($this->onceListeners[$event])) {
            $this->onceListeners[$event] = array_filter(
                $this->onceListeners[$event],
                fn($h) => $h !== $handler
            );
            $removed = true;
        }

        return $removed;
    }

    // ── Publicar evento ────────────────────────────────────────────────────
    public function publish(string $event, array $payload): void
    {
        echo "  [BUS] Publicando evento: '$event'\n";

        // Ejecutar listeners permanentes
        foreach ($this->listeners[$event] ?? [] as $handler) {
            $handler($payload);
        }

        // Ejecutar y limpiar listeners "once"
        foreach ($this->onceListeners[$event] ?? [] as $handler) {
            $handler($payload);
        }
        // Una vez ejecutados, los eliminamos
        unset($this->onceListeners[$event]);
    }
}

// ══════════════════════════════════════════
//  LISTENERS para 'order.created' (del ejemplo original)
// ══════════════════════════════════════════

$onOrderCreated_Pagos = function (array $order): void {
    echo "  💳 Pagos: procesando orden {$order['id']} por \${$order['total']}\n";
};

$onOrderCreated_Email = function (array $order): void {
    echo "  📧 Email: enviando confirmación a {$order['user_email']}\n";
};

// ══════════════════════════════════════════
//  LISTENERS para 'user.registered' (NUEVO)
// ══════════════════════════════════════════

// Listener 1: Email de bienvenida
$onUserRegistered_Welcome = function (array $user): void {
    echo "  📨 Email de bienvenida enviado a {$user['email']} (Hola, {$user['name']}!)\n";
};

// Listener 2: Crear perfil en la DB
$onUserRegistered_Profile = function (array $user): void {
    echo "  🗄️  Perfil creado en DB para usuario ID={$user['id']}, nombre={$user['name']}\n";
};

// Listener 3: Registrar en analytics
$onUserRegistered_Analytics = function (array $user): void {
    echo "  📊 Analytics: nuevo usuario registrado — ID={$user['id']}, email={$user['email']}\n";
};

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════
$bus = new EventBus();

echo "====================================\n";
echo " DEMO 1 — Evento order.created\n";
echo "====================================\n";

$bus->subscribe('order.created', $onOrderCreated_Pagos);
$bus->subscribe('order.created', $onOrderCreated_Email);

$bus->publish('order.created', [
    'id'         => 'order_abc',
    'user_email' => 'user@example.com',
    'total'      => 99.90,
]);

echo "\n====================================\n";
echo " DEMO 2 — Evento user.registered con 3 listeners\n";
echo "====================================\n";

$bus->subscribe('user.registered', $onUserRegistered_Welcome);
$bus->subscribe('user.registered', $onUserRegistered_Profile);
$bus->subscribe('user.registered', $onUserRegistered_Analytics);

$bus->publish('user.registered', [
    'id'    => 42,
    'email' => 'maria@example.com',
    'name'  => 'María López',
]);

echo "\n====================================\n";
echo " DEMO 3 — unsubscribe\n";
echo "====================================\n";

echo "Cancelando suscripción del listener de Analytics...\n";
$bus->unsubscribe('user.registered', $onUserRegistered_Analytics);

echo "Publicando user.registered de nuevo (analytics NO debe aparecer):\n";
$bus->publish('user.registered', [
    'id'    => 43,
    'email' => 'carlos@example.com',
    'name'  => 'Carlos Ruiz',
]);

echo "\n====================================\n";
echo " DEMO 4 — subscribeOnce\n";
echo "====================================\n";

$onlyOnce = function (array $user): void {
    echo "  🔔 ONCE: Notificación de administrador (solo la primera vez): nuevo usuario {$user['name']}\n";
};

$bus->subscribeOnce('user.registered', $onlyOnce);

echo "Primera publicación (el listener 'once' DEBE ejecutarse):\n";
$bus->publish('user.registered', ['id' => 44, 'email' => 'a@a.com', 'name' => 'Primer Usuario']);

echo "\nSegunda publicación (el listener 'once' NO debe ejecutarse):\n";
$bus->publish('user.registered', ['id' => 45, 'email' => 'b@b.com', 'name' => 'Segundo Usuario']);

echo "\nFIN DE LA DEMO\n";
