<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Services;

use Lopezsoft\PdfExcelGenerator\Contracts\ChromePoolInterface;
use Lopezsoft\PdfExcelGenerator\Exceptions\ChromeNotFoundException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Process\Process;

/**
 * Implementación del pool de Chrome para reutilización de instancias.
 *
 * VENTAJA: Reduce tiempo de generación de PDFs:
 * - Sin pool: ~4s por PDF (lanza Chrome cada vez)
 * - Con pool: ~1.5s por PDF (reutiliza instancia existente)
 *
 * USO:
 * ```php
 * use Lopezsoft\PdfExcelGenerator\Services\ChromePool;
 *
 * // Iniciar pool (una vez al inicio de la aplicación)
 * ChromePool::getInstance()->start();
 *
 * // Usar normalmente el generador (automáticamente usará el pool)
 * $generator->html($html)->savePdf('output.pdf');
 *
 * // Detener pool (al finalizar la aplicación)
 * ChromePool::getInstance()->stop();
 * ```
 *
 * IMPORTANTE: El pool es opcional. Si no está activo, el generador
 * funcionará normalmente (modo standalone).
 */
class ChromePool implements ChromePoolInterface
{
    /**
     * Instancia singleton.
     */
    private static ?self $instance = null;

    /**
     * WebSocket endpoint de Chrome.
     */
    private ?string $wsEndpoint = null;

    /**
     * Proceso de Chrome en background.
     */
    private ?Process $chromeProcess = null;

    /**
     * Path de Chrome.
     */
    private ?string $chromePath = null;

    /**
     * Configuración del pool.
     *
     * @var array<string, mixed>
     */
    private array $config = [];

    /**
     * Logger PSR-3.
     */
    private LoggerInterface $logger;

    /**
     * Constructor privado (Singleton).
     */
    private function __construct()
    {
        // Cargar configuración
        $this->config = config('pdf-excel-generator.chrome_pool', [
            'enabled' => false,
            'debug_port' => null,
            'startup_timeout' => 5,
            'connection_retries' => 3,
            'auto_restart' => true,
        ]);

        $this->logger = new NullLogger();
    }

    /**
     * Establece el logger PSR-3.
     *
     * @param LoggerInterface $logger
     * @return self
     */
    public function setLogger(LoggerInterface $logger): self
    {
        $this->logger = $logger;
        return $this;
    }

    /**
     * Obtiene la instancia singleton.
     *
     * @return self
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * {@inheritDoc}
     */
    public function getEndpoint(): string
    {
        if ($this->wsEndpoint === null) {
            throw new ChromeNotFoundException('Chrome pool is not started. Call start() first.');
        }

        // Verificar que Chrome sigue vivo
        if ($this->chromeProcess !== null && !$this->chromeProcess->isRunning()) {
            // Chrome crasheó, reiniciar si está habilitado
            if ($this->config['auto_restart']) {
                $this->restart();
            } else {
                throw new ChromeNotFoundException('Chrome pool process died and auto_restart is disabled');
            }
        }

        return $this->wsEndpoint;
    }

    /**
     * {@inheritDoc}
     */
    public function isActive(): bool
    {
        return $this->wsEndpoint !== null 
            && $this->chromeProcess !== null 
            && $this->chromeProcess->isRunning();
    }

    /**
     * Verifica si el pool está habilitado en la configuración.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false);
    }

    /**
     * {@inheritDoc}
     */
    public function start(?string $chromePath = null): void
    {
        // Verificar si el pool está habilitado
        if (!$this->isEnabled()) {
            throw new \RuntimeException(
                'Chrome Pool is disabled. Enable it in config/pdf-excel-generator.php ' .
                'by setting chrome_pool.enabled to true, or use CHROME_POOL_ENABLED=true in .env'
            );
        }

        if ($this->isActive()) {
            return; // Ya está iniciado
        }

        $this->chromePath = $chromePath ?? config('pdf-excel-generator.chrome_path') ?? $this->detectChromePath();

        // Validar Chrome path solo si es posible (evitar errores de open_basedir)
        $canValidate = false;
        
        set_error_handler(function() {}, E_WARNING);
        $exists = file_exists($this->chromePath);
        restore_error_handler();
        
        // Si file_exists funciona o es un symlink, validamos
        if ($exists || is_link($this->chromePath)) {
            $canValidate = true;
        }
        
        // Solo lanzar excepción si podemos validar y el archivo no existe
        if ($canValidate && !$exists && !is_link($this->chromePath)) {
            throw ChromeNotFoundException::invalidPath($this->chromePath);
        }

        // Usar puerto configurado o encontrar uno disponible
        $debugPort = $this->config['debug_port'] ?? $this->findAvailablePort();
        
        $command = [
            $this->chromePath,
            '--headless',
            '--disable-gpu',
            '--no-sandbox',
            '--disable-setuid-sandbox',
            '--disable-dev-shm-usage',
            "--remote-debugging-port={$debugPort}",
        ];

        $this->chromeProcess = new Process($command);
        $this->chromeProcess->start();

        // US-11: Polling no-bloqueante en lugar de sleep fijo
        $startupTimeout = $this->config['startup_timeout'] ?? 5;
        $this->wsEndpoint = $this->pollForEndpoint($debugPort, $startupTimeout);

        if ($this->wsEndpoint === null) {
            $this->stop();
            $this->logger->error('Chrome Pool: failed to start after polling', [
                'timeout_seconds' => $startupTimeout,
                'port' => $debugPort,
            ]);
            throw new ChromeNotFoundException('Failed to start Chrome pool after ' . $startupTimeout . 's');
        }

        $this->logger->info('Chrome Pool started', [
            'endpoint' => $this->wsEndpoint,
            'port' => $debugPort,
        ]);
    }

    /**
     * US-11: Polling no-bloqueante para obtener el endpoint.
     *
     * Consulta cada 200ms el endpoint HTTP de Chrome hasta que esté listo
     * o se agote el timeout. Típicamente arranca en < 1s.
     *
     * @param int $debugPort Puerto de debugging
     * @param int $timeoutSeconds Timeout total en segundos
     * @return string|null WebSocket endpoint o null si falla
     */
    private function pollForEndpoint(int $debugPort, int $timeoutSeconds): ?string
    {
        $pollingIntervalUs = 200_000; // 200ms en microsegundos
        $maxAttempts = (int) ceil(($timeoutSeconds * 1_000_000) / $pollingIntervalUs);

        for ($attempt = 0; $attempt < $maxAttempts; $attempt++) {
            $endpoint = $this->tryFetchEndpoint($debugPort);

            if ($endpoint !== null) {
                return $endpoint;
            }

            // Verificar que el proceso de Chrome no haya muerto
            if ($this->chromeProcess !== null && !$this->chromeProcess->isRunning()) {
                return null;
            }

            usleep($pollingIntervalUs);
        }

        return null;
    }

    /**
     * Intenta obtener el WebSocket endpoint de Chrome una sola vez.
     *
     * @param int $debugPort
     * @return string|null
     */
    private function tryFetchEndpoint(int $debugPort): ?string
    {
        $url = "http://127.0.0.1:{$debugPort}/json/version";

        $context = stream_context_create([
            'http' => [
                'timeout' => 1,
                'ignore_errors' => true,
            ],
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            return null;
        }

        $data = json_decode($response, true);

        return $data['webSocketDebuggerUrl'] ?? null;
    }

    /**
     * US-12: Obtiene el endpoint con backoff exponencial.
     *
     * Si el pool está activo pero la conexión falla, intenta reconectar
     * 3 veces con backoff exponencial (250ms, 500ms, 1s).
     * Si falla todos los reintentos, retorna null (el caller debe degradar a standalone).
     *
     * @return string|null El endpoint WebSocket o null si falla definitivamente
     */
    public function getEndpointWithBackoff(): ?string
    {
        // Si funciona directamente, retornar
        if ($this->isActive() && $this->wsEndpoint !== null) {
            return $this->wsEndpoint;
        }

        // Intentar reconectar con backoff exponencial
        $backoffMs = [250, 500, 1000];

        foreach ($backoffMs as $delayMs) {
            $this->logger->warning('Chrome Pool: connection lost, retrying...', [
                'delay_ms' => $delayMs,
            ]);

            usleep($delayMs * 1000);

            try {
                $this->restart();

                if ($this->isActive() && $this->wsEndpoint !== null) {
                    $this->logger->info('Chrome Pool: reconnected successfully');
                    return $this->wsEndpoint;
                }
            } catch (\Throwable $e) {
                $this->logger->warning('Chrome Pool: reconnect attempt failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->logger->error('Chrome Pool: all reconnect attempts failed, falling back to standalone');

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function stop(): void
    {
        if ($this->chromeProcess !== null) {
            $this->chromeProcess->stop();
            $this->chromeProcess = null;
        }

        $this->wsEndpoint = null;
    }

    /**
     * {@inheritDoc}
     */
    public function restart(): void
    {
        $this->stop();
        $this->start($this->chromePath);
    }

    /**
     * Detecta automáticamente el path de Chrome.
     *
     * @return string
     * @throws ChromeNotFoundException
     */
    private function detectChromePath(): string
    {
        // Intentar leer desde variable de entorno
        $envPath = getenv('CHROME_PATH');
        if ($envPath !== false) {
            // Validar con manejo de open_basedir
            set_error_handler(function() {}, E_WARNING);
            $exists = file_exists($envPath);
            restore_error_handler();
            
            if ($exists || is_link($envPath)) {
                return $envPath;
            }
            
            // Si CHROME_PATH está configurado pero no podemos validar (open_basedir),
            // confiar en la configuración del usuario
            if ($envPath) {
                return $envPath;
            }
        }

        // Detección según OS
        if (PHP_OS_FAMILY === 'Windows') {
            $possiblePaths = [
                'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
                'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
            ];
        } elseif (PHP_OS_FAMILY === 'Linux') {
            $possiblePaths = [
                '/usr/bin/google-chrome',
                '/usr/bin/chromium-browser',
                '/usr/bin/chromium',
            ];
        } elseif (PHP_OS_FAMILY === 'Darwin') {
            $possiblePaths = [
                '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
            ];
        } else {
            throw ChromeNotFoundException::notInstalled();
        }

        foreach ($possiblePaths as $path) {
            // Validar con manejo de open_basedir
            set_error_handler(function() {}, E_WARNING);
            $exists = file_exists($path);
            restore_error_handler();
            
            if ($exists) {
                return $path;
            }
        }

        throw ChromeNotFoundException::notInstalled();
    }

    /**
     * Encuentra un puerto disponible para debugging.
     *
     * @return int
     */
    private function findAvailablePort(): int
    {
        // Intentar puerto por defecto primero
        $port = 9222;

        // Verificar si está disponible
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
        if ($socket === false) {
            return $port; // Puerto disponible
        }

        fclose($socket);

        // Buscar puerto aleatorio
        for ($i = 0; $i < 10; $i++) {
            $port = rand(9223, 9999);
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
            if ($socket === false) {
                return $port;
            }
            fclose($socket);
        }

        return 9222; // Fallback
    }

    /**
     * Prevenir clonación (Singleton).
     */
    private function __clone()
    {
        // No clonable
    }

    /**
     * Prevenir deserialización (Singleton).
     */
    public function __wakeup()
    {
        throw new \Exception('Cannot unserialize singleton');
    }
}
