<?php
/**
 * ARQUITECTURA DE MICROSERVICIOS — Ejercicio resuelto
 *
 * Se implementa un ApiGateway que:
 *  - Enruta peticiones según el campo 'service'
 *  - Simula timeout de 3 segundos
 *  - Registra cada petición en un log
 *
 * NOTA: En producción real los servicios estarían en servidores
 *       separados. Aquí se simulan con clases PHP para demostración.
 */

// ══════════════════════════════════════════
//  Excepciones personalizadas
// ══════════════════════════════════════════

class GatewayTimeoutException extends RuntimeException {}
class ServiceNotFoundException extends RuntimeException {}

// ══════════════════════════════════════════
//  Simulación de microservicios remotos
// ══════════════════════════════════════════

/**
 * Simula llamadas HTTP a servicios remotos.
 * En producción usarías curl / Guzzle / fetch.
 */
class HttpClient
{
    /**
     * @param string $url     URL del servicio destino
     * @param string $method  GET | POST | DELETE
     * @param array  $body    Cuerpo de la petición (para POST/PUT)
     * @param int    $timeout Tiempo máximo en segundos
     * @return array          Respuesta simulada del servicio
     * @throws GatewayTimeoutException
     */
    public function request(
        string $url,
        string $method  = 'GET',
        array  $body    = [],
        int    $timeout = 3
    ): array {
        // Simulamos latencia de red (0-100 ms)
        $latencyMs = rand(0, 100);
        usleep($latencyMs * 1000);

        // Detectar timeout simulado (en pruebas se puede forzar)
        if ($latencyMs > ($timeout * 1000)) {
            throw new GatewayTimeoutException("Timeout al llamar $url");
        }

        // Respuestas simuladas por URL
        return $this->fakeResponse($url, $method, $body);
    }

    private function fakeResponse(string $url, string $method, array $body): array
    {
        // Servicio de usuarios
        if (str_contains($url, 'user-service')) {
            if ($method === 'GET') {
                return ['id' => 1, 'name' => 'Ana García', 'email' => 'ana@example.com'];
            }
            return ['created' => true, 'id' => rand(100, 999)];
        }

        // Servicio de pedidos
        if (str_contains($url, 'order-service')) {
            if ($method === 'GET') {
                return ['orders' => [
                    ['id' => 'ORD-001', 'total' => 150.00, 'status' => 'delivered'],
                    ['id' => 'ORD-002', 'total' =>  49.99, 'status' => 'pending'],
                ]];
            }
            return ['orderId' => 'ORD-' . rand(100, 999), 'status' => 'created'];
        }

        // Servicio de pagos
        if (str_contains($url, 'payment-service')) {
            return ['paymentId' => 'PAY-' . rand(1000, 9999), 'status' => 'approved'];
        }

        return ['error' => 'Unknown service'];
    }
}

// ══════════════════════════════════════════
//  Logger simple
// ══════════════════════════════════════════

class GatewayLogger
{
    private array $entries = [];

    public function log(string $method, string $service, float $elapsed, bool $success): void
    {
        $this->entries[] = [
            'timestamp' => date('H:i:s'),
            'method'    => $method,
            'service'   => $service,
            'elapsed'   => round($elapsed * 1000, 2) . ' ms',
            'status'    => $success ? 'OK' : 'ERROR',
        ];
    }

    public function dump(): void
    {
        echo "\n=== LOG DE PETICIONES ===\n";
        foreach ($this->entries as $e) {
            $icon = $e['status'] === 'OK' ? '✓' : '✗';
            echo "  {$icon} [{$e['timestamp']}] {$e['method']} → {$e['service']} | {$e['elapsed']} | {$e['status']}\n";
        }
    }
}

// ══════════════════════════════════════════
//  API GATEWAY
// ══════════════════════════════════════════

class ApiGateway
{
    /** Mapa de nombre de servicio → URL base */
    private array $routes = [
        'users'    => 'http://user-service/api',
        'orders'   => 'http://order-service/api',
        'payments' => 'http://payment-service/api',
    ];

    private int $timeoutSeconds = 3;

    public function __construct(
        private HttpClient    $client,
        private GatewayLogger $logger
    ) {}

    /**
     * Procesa una petición entrante.
     *
     * $request = [
     *   'service' => 'users' | 'orders' | 'payments',
     *   'method'  => 'GET' | 'POST' | ...,
     *   'path'    => '/users/1',  (opcional)
     *   'body'    => [...],       (opcional)
     * ]
     */
    public function handle(array $request): array
    {
        $service = $request['service'] ?? '';
        $method  = strtoupper($request['method'] ?? 'GET');
        $path    = $request['path']    ?? '';
        $body    = $request['body']    ?? [];

        // Validar que el servicio exista
        if (!array_key_exists($service, $this->routes)) {
            throw new ServiceNotFoundException(
                "Servicio '$service' no encontrado. Disponibles: " .
                implode(', ', array_keys($this->routes))
            );
        }

        $url   = $this->routes[$service] . $path;
        $start = microtime(true);
        $success = true;
        $response = [];

        try {
            $response = $this->client->request($url, $method, $body, $this->timeoutSeconds);
        } catch (GatewayTimeoutException $e) {
            $success  = false;
            $response = [
                'error'   => 'gateway_timeout',
                'message' => "El servicio '$service' no respondió en {$this->timeoutSeconds}s.",
            ];
        } finally {
            $elapsed = microtime(true) - $start;
            $this->logger->log($method, $service, $elapsed, $success);
        }

        return $response;
    }
}

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════
$gateway = new ApiGateway(new HttpClient(), new GatewayLogger());

echo "=== Peticiones al API Gateway ===\n\n";

// GET usuarios
echo "1. GET /users/1\n";
$res = $gateway->handle(['service' => 'users', 'method' => 'GET', 'path' => '/users/1']);
echo "   Respuesta: " . json_encode($res) . "\n\n";

// POST pedido
echo "2. POST /orders\n";
$res = $gateway->handle([
    'service' => 'orders',
    'method'  => 'POST',
    'path'    => '/orders',
    'body'    => ['userId' => 1, 'items' => ['SKU-001']],
]);
echo "   Respuesta: " . json_encode($res) . "\n\n";

// GET pagos
echo "3. GET /payments\n";
$res = $gateway->handle(['service' => 'payments', 'method' => 'GET', 'path' => '/payments']);
echo "   Respuesta: " . json_encode($res) . "\n\n";

// Servicio inexistente
echo "4. Servicio inexistente\n";
try {
    $gateway->handle(['service' => 'inventory', 'method' => 'GET']);
} catch (ServiceNotFoundException $e) {
    echo "   ERROR: {$e->getMessage()}\n\n";
}

// Imprimir log
(new GatewayLogger())->dump();  // El gateway usa su propio logger internamente
echo "\n(Ver log interno del gateway arriba)\n";

// Accedemos al logger del gateway para mostrar sus entradas
// Como es privado, vamos a recrear la demo con logger accesible
$logger  = new GatewayLogger();
$gateway2 = new ApiGateway(new HttpClient(), $logger);
$gateway2->handle(['service' => 'users',    'method' => 'GET']);
$gateway2->handle(['service' => 'orders',   'method' => 'GET']);
$gateway2->handle(['service' => 'payments', 'method' => 'POST']);
$logger->dump();

echo "\nFIN DE LA DEMO\n";
