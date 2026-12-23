<?php

use Kotchasan\Http\Request;

/**
 * Kotchasan Class
 *
 * This class serves as the main entry point for Kotchasan applications.
 * It initializes the application with configuration settings and handles
 * the request routing.
 *
 * @package Kotchasan
 */
class Kotchasan extends Kotchasan\KBase
{
    /**
     * Default charset (recommended utf-8).
     *
     * @var string
     */
    public $char_set = 'utf-8';

    /**
     * คอนโทรลเลอร์ปริยายของเว็บ
     *
     * ไฟล์ทางเข้าที่มีไว้เสิร์ฟงานเดียว (export.php · sitemap.php · robots.php ·
     * manifest.php) กำหนด defaultController ทับค่านี้ run() จึงใช้ความต่างตรงนี้
     * บอก Router ว่า "ปักคอนโทรลเลอร์ไว้แล้ว อย่าให้ URL เลือกคลาสเอง"
     */
    const DEFAULT_CONTROLLER = 'Index\Index\Controller';

    /**
     * The main controller.
     *
     * @var string
     */
    public $defaultController = self::DEFAULT_CONTROLLER;

    /**
     * The main router.
     *
     * @var string
     */
    public $defaultRouter = 'Kotchasan\Router';

    /**
     * Stores DEBUG information.
     *
     * @var array
     */
    public static $debugger = null;

    /**
     * Singleton instance of the class.
     *
     * @var Singleton
     */
    private static $instance = null;

    /**
     * Creates a web application instance. Can only be called once.
     *
     * @param mixed $cfg Name of the class or an object of the Config class. If not specified, \Kotchasan\Config will be used.
     *
     * @return static
     */
    public static function createWebApplication($cfg = null)
    {
        if (null === self::$instance) {
            self::$instance = new static($cfg);
        }
        return self::$instance;
    }

    /**
     * Runs the web page.
     */
    public function run()
    {
        $router = new $this->defaultRouter();
        // ทางเข้าที่ปักคอนโทรลเลอร์ของตัวเองไว้ ห้ามให้ URL พาไปคลาสอื่น
        $router->init($this->defaultController, $this->defaultController !== self::DEFAULT_CONTROLLER);
    }

    /**
     * Returns the configuration object.
     *
     * @return \Kotchasan\Config
     */
    public function config()
    {
        return self::$cfg;
    }

    /**
     * Class constructor (private, Singleton).
     *
     * @param mixed $cfg Name of the class or an object of the Config class. If not specified, \Kotchasan\Config will be used.
     */
    private function __construct($cfg)
    {
        /* Request Class with Apache HTTP headers */
        self::$request = new Request(true);

        /* Config */
        if (empty($cfg)) {
            self::$cfg = \Kotchasan\Config::create();
        } elseif (is_string($cfg)) {
            self::$cfg = $cfg::create();
        } else {
            self::$cfg = $cfg;
        }

        /* Charset */
        ini_set('default_charset', $this->char_set);
        if (extension_loaded('mbstring')) {
            mb_internal_encoding($this->char_set);
        }

        /* Time Zone */
        @date_default_timezone_set(self::$cfg->timezone);

        /* Custom site initialization */
        if (is_string($cfg) && method_exists($cfg, 'init')) {
            $cfg::init(self::$cfg);
        }

        // If JWT secret is configured, run JwtMiddleware early to populate request attributes
        if (!empty(self::$cfg->jwt_secret)) {
            try {
                $jwtMw = new \Kotchasan\Http\Middleware\JwtMiddleware(self::$cfg->jwt_secret);
                // handle may return Response or modified Request; we only need attributes populated
                $jwtMw->handle(self::$request);
            } catch (\Throwable $e) {
                // ignore middleware failures to keep backward compatibility
            }
        }

        // Initialize database query cache if enabled
        // An application whose own default lifetime is above 0 (Gcms\Config) reads a 0
        // saved in the settings as "disabled", which is what the settings page says
        $cacheDefault = (int) (get_class_vars(get_class(self::$cfg))['cache_expire'] ?? 0);
        $cacheOff = $cacheDefault > 0 && (int) (self::$cfg->cache_expire ?? 0) === 0;
        if (defined('DB_CACHE') && DB_CACHE && !$cacheOff) {
            // Define cache constants based on configuration if not already defined (default 3600 seconds)
            if (!defined('CACHE_TTL')) {
                // cache_expire is 0 in Kotchasan\Config unless the site sets it, and a TTL
                // of 0 is "never expires": cached rows outlived changes made outside Kotchasan
                $ttl = (int) (self::$cfg->cache_expire ?? 0);
                define('CACHE_TTL', $ttl > 0 ? $ttl : 3600);
            }

            $this->initializeQueryCache();
        }
    }

    /**
     * Initialize query cache for database operations.
     *
     * @return void
     */
    protected function initializeQueryCache(): void
    {
        try {
            $cacheConfig = [
                'driver' => defined('CACHE_DRIVER') ? CACHE_DRIVER : 'file',
                'ttl' => CACHE_TTL
            ];

            // Add driver-specific configuration
            switch ($cacheConfig['driver']) {
            case 'file':
                $cacheConfig['path'] = defined('ROOT_PATH') && defined('DATA_FOLDER')
                    ? ROOT_PATH.DATA_FOLDER.'cache/'
                    : null;
                break;

            case 'redis':
                // Redis configuration from config if available
                if (isset(self::$cfg->redis_host)) {
                    $cacheConfig['host'] = self::$cfg->redis_host;
                }
                if (isset(self::$cfg->redis_port)) {
                    $cacheConfig['port'] = self::$cfg->redis_port;
                }
                if (isset(self::$cfg->redis_password)) {
                    $cacheConfig['password'] = self::$cfg->redis_password;
                }
                if (isset(self::$cfg->redis_database)) {
                    $cacheConfig['database'] = self::$cfg->redis_database;
                }
                break;
            }

            // Configure cache if Database is available
            if (class_exists('\Kotchasan\Database')) {
                \Kotchasan\Database::configureCache($cacheConfig, $cacheConfig['ttl']);
            }
        } catch (\Throwable $e) {
            // Log error but don't fail - cache is optional
            if (defined('DEBUG') && DEBUG > 0) {
                error_log('Failed to initialize query cache: '.$e->getMessage());
            }
        }
    }
}
