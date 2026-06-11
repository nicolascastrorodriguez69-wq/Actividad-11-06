<?php
/**
 * ARQUITECTURA HEXAGONAL — Ejercicio resuelto
 *
 * Se define el puerto NotificationPort con 3 adaptadores:
 *   - EmailNotification  (simula envío por email)
 *   - SmsNotification    (simula envío por SMS)
 *   - NullNotification   (no hace nada — para tests)
 *
 * Y el use case SendWelcomeUseCase que usa el puerto.
 * El dominio nunca sabe qué adaptador se usa → intercambiable.
 */

// ══════════════════════════════════════════
//  ENTIDADES DEL DOMINIO
// ══════════════════════════════════════════

class User
{
    public function __construct(
        public readonly int    $id,
        public readonly string $email,
        public readonly string $name,
        public readonly string $phone = ''
    ) {}
}

// ══════════════════════════════════════════
//  PUERTO (interfaz del dominio)
// ══════════════════════════════════════════

/**
 * Puerto de notificaciones.
 * El dominio solo conoce esta interfaz, nunca los adaptadores.
 */
interface NotificationPort
{
    /**
     * Envía una notificación.
     *
     * @param string $to      Destinatario (email, teléfono, etc.)
     * @param string $message Contenido del mensaje
     */
    public function send(string $to, string $message): void;
}

// ══════════════════════════════════════════
//  ADAPTADORES (infraestructura)
// ══════════════════════════════════════════

/**
 * Adaptador Email — simula envío con echo.
 * En producción usaría PHPMailer, SendGrid, SES, etc.
 */
class EmailNotification implements NotificationPort
{
    public function send(string $to, string $message): void
    {
        echo "  📧 [EMAIL] Para: $to\n";
        echo "     Mensaje: $message\n";
    }
}

/**
 * Adaptador SMS — simula envío con echo diferente.
 * En producción usaría Twilio, Nexmo, etc.
 */
class SmsNotification implements NotificationPort
{
    public function send(string $to, string $message): void
    {
        // Los SMS tienen límite de 160 caracteres
        $sms = strlen($message) > 160 ? substr($message, 0, 157) . '...' : $message;
        echo "  📱 [SMS]   Para: $to\n";
        echo "     Mensaje: $sms\n";
    }
}

/**
 * Adaptador Null — no hace absolutamente nada.
 * Útil en tests para no enviar notificaciones reales.
 */
class NullNotification implements NotificationPort
{
    public function send(string $to, string $message): void
    {
        // Silencio total — no hace nada a propósito
        // Es el "agujero negro" de las notificaciones
    }
}

/**
 * EXTRA: Adaptador Logger — registra en log en vez de enviar.
 * Muestra cómo se pueden agregar adaptadores sin tocar el dominio.
 */
class LogNotification implements NotificationPort
{
    private array $log = [];

    public function send(string $to, string $message): void
    {
        $entry = ['to' => $to, 'message' => $message, 'at' => date('H:i:s')];
        $this->log[] = $entry;
        echo "  📋 [LOG]   Registrado mensaje para '$to' a las {$entry['at']}\n";
    }

    public function getLog(): array
    {
        return $this->log;
    }
}

// ══════════════════════════════════════════
//  USE CASE DEL DOMINIO
// ══════════════════════════════════════════

/**
 * Enviar mensaje de bienvenida a un usuario recién registrado.
 * Solo conoce NotificationPort, nunca EmailNotification ni SmsNotification.
 */
class SendWelcomeUseCase
{
    public function __construct(private NotificationPort $notification) {}

    public function execute(User $user): void
    {
        $contact = $user->phone !== '' ? $user->phone : $user->email;

        $message = "¡Bienvenido/a a nuestra plataforma, {$user->name}! "
                 . "Tu cuenta ha sido creada exitosamente. "
                 . "Si tienes dudas, contáctanos en soporte@app.com";

        $this->notification->send($contact, $message);
    }
}

// ═══════════════════════════════════════════
//  DEMO
// ═══════════════════════════════════════════

$userEmail = new User(1, 'ana@example.com', 'Ana García');
$userPhone = new User(2, 'luis@example.com', 'Luis Pérez', '+57 301 555 1234');

echo "====================================\n";
echo " ADAPTADOR: EmailNotification\n";
echo "====================================\n";
$useCase = new SendWelcomeUseCase(new EmailNotification());
$useCase->execute($userEmail);
$useCase->execute($userPhone);   // Usará el email porque no hay teléfono... wait, sí hay
// Corrección: el use case usa phone si existe
$ucEmail = new SendWelcomeUseCase(new EmailNotification());
$ucEmail->execute($userEmail);

echo "\n====================================\n";
echo " ADAPTADOR: SmsNotification\n";
echo "====================================\n";
$ucSms = new SendWelcomeUseCase(new SmsNotification());
$ucSms->execute($userPhone);

echo "\n====================================\n";
echo " ADAPTADOR: NullNotification (tests)\n";
echo "====================================\n";
echo "  (No aparece nada — así funciona en tests unitarios)\n";
$ucNull = new SendWelcomeUseCase(new NullNotification());
$ucNull->execute($userEmail);
$ucNull->execute($userPhone);
echo "  Use case ejecutado sin errores. El test puede verificar\n";
echo "  el estado del dominio sin efectos secundarios.\n";

echo "\n====================================\n";
echo " ADAPTADOR EXTRA: LogNotification\n";
echo "====================================\n";
$logAdapter = new LogNotification();
$ucLog = new SendWelcomeUseCase($logAdapter);
$ucLog->execute($userEmail);
$ucLog->execute($userPhone);
echo "\n  Entradas del log:\n";
foreach ($logAdapter->getLog() as $entry) {
    echo "    • [{$entry['at']}] → {$entry['to']}\n";
}

echo "\n====================================\n";
echo " CLAVE DE LA ARQUITECTURA HEXAGONAL\n";
echo "====================================\n";
echo "  El use case SendWelcomeUseCase es IDÉNTICO en los 4 casos.\n";
echo "  Solo cambia el adaptador que se inyecta → bajo acoplamiento.\n";
echo "  El dominio no importa ninguna clase de infraestructura.\n";

echo "\nFIN DE LA DEMO\n";
