<?php
namespace Kotchasan;

/**
 * Kotchasan Router Class
 *
 * This class handles routing for the Kotchasan framework,
 * allowing for flexible URL patterns and module handling.
 *
 * @package Kotchasan
 */
class Router extends \Kotchasan\KBase
{
    /**
     * Rules for website page routing.
     *
     * @var array
     */
    protected $rules = [
        // /api/v1/auth/login
        // The controller segment must accept digits: generated modules name
        // controllers after their source sheet (sheet1) and de-duplicate
        // colliding names with a numeric suffix (products2). Without 0-9 the
        // match stops at the digit and routes to the wrong class.
        // "api" must be a whole path segment: /xapi/index/auth is not an API path.
        '/(?:^|\/)(api)(\.php)?\/([a-z0-9]+)\/([a-z0-9\-_]+)(\/([0-9a-z\-_]+))?/i' => ['_dir', '', 'module', 'method', '', 'action'],
        // index.php/module/controller|model/folder/_dir/_method
        '/^[a-z0-9]+\.php\/([a-z]+)\/(controller|model)(\/([\/a-z0-9_]+)\/([a-z0-9_]+))?$/i' => ['module', '_mvc', '', '_dir', '_method'],
        // index/model/_dir
        '/([a-z]+)\/(model|controller|view)\/([a-z0-9_]+)/i' => ['module', '_mvc', '_dir'],
        // module/alias
        '/^([a-z]+)\/(.*)$/' => ['module', 'alias'],
        // module, module.php
        '/^([a-z0-9_]+)(\.php)?$/' => ['module'],
        // alias
        '/^(.*)$/' => ['alias']
    ];

    /**
     * กุญแจภายในที่ "กฎเส้นทาง" เท่านั้นเป็นคนกำหนด ห้ามรับค่าจากผู้ใช้
     *
     * ⚠️ parseRoutes() เอา query string มาเป็นฐานแล้วเติมค่าที่จับได้จากกฎลงไป
     * เฉพาะคีย์ที่ยังว่าง ค่าที่มากับ URL จึงชนะกฎเสมอ ถ้าไม่ตัดทิ้งก่อน ใครก็ได้
     * ที่ต่อ ?_class=Any/Class&_method=any ท้าย URL จะสั่งสร้างคลาสอะไรก็ได้ใน
     * ระบบแล้วเรียกเมธอดอะไรก็ได้ โดยข้ามด่านทั้งหมดของ ApiController::index()
     * (ไวต์ลิสต์ api_ips และ isRoutableAction)
     *
     * @var array
     */
    protected $reservedKeys = ['_class', '_method', '_mvc', '_dir'];

    /**
     * ชื่อ attribute ของ Request ที่เก็บค่าซึ่งได้จาก path เท่านั้น
     *
     * query string ของผู้เรียกปนกับค่าจากกฎใน getQueryParams() และชนะเมื่อชื่อซ้ำกัน
     * ใครที่ต้องรู้ว่า "URL นี้ชี้ไปที่ไหน" (ApiController::index()) จึงต้องอ่านจากที่นี่
     */
    const ROUTE_ATTRIBUTE = 'route';

    /**
     * Initialize the Router.
     *
     * @param string $className The class to receive values from the Router.
     * @param bool $lockController true = entry point นี้ปักคอนโทรลเลอร์ของตัวเอง
     *                             ไว้แล้ว (export.php · sitemap.php · robots.php ·
     *                             manifest.php) เส้นทางใน URL จึงเลือกคลาสอื่น
     *                             ไม่ได้ ค่าปริยาย false = เส้นทางเลือกได้ตามเดิม
     *                             (index.php ของเว็บแบบเดิม และ api.php)
     * @throws \InvalidArgumentException If the target class is not found.
     * @return static
     */
    public function init($className, $lockController = false)
    {
        // ⚠️ ตัดกุญแจภายในที่มากับ query string ทิ้งก่อนเสมอ ดูคำอธิบายที่ $reservedKeys
        $queryParams = self::$request->getQueryParams();
        foreach ($this->reservedKeys as $_key) {
            unset($queryParams[$_key]);
        }

        // ⚠️ ปลายทางมาจาก path เท่านั้น ถ้าปล่อยให้ ?module=&method= ใน query เลือกคลาสได้
        // ด่านที่ตรวจจาก path (เช่นคอนโซลกลางของระบบหลายไซต์) จะถูกข้ามด้วย
        // /api/index/auth?module=sysadmin&method=customers
        $route = $this->parseRoutes(self::$request->getUri()->getPath(), []);
        // ค่าที่คอนโทรลเลอร์อ่านได้ — query ของผู้เรียกชนะเหมือนเดิม เป็นข้อมูล ไม่ใช่เส้นทาง
        $modules = $queryParams + $route;

        if ($lockController) {
            // ไฟล์ทางเข้าที่มีไว้เสิร์ฟคอนโทรลเลอร์ตัวเดียว — เส้นทางแบบ MVC เก่า
            // (export.php/module/controller/dir/method) ต้องไม่พาไปคลาสอื่น
            $method = 'index';
        } elseif (isset($route['_class']) && isset($route['_method'])) {
            // Specify the Class and Method directly
            // Custom Router rules must be written to constrain it
            $className = str_replace('/', '\\', $route['_class']);
            $method = $route['_method'];
        } elseif ($this->isApiEntry() || (isset($route['_dir']) && $route['_dir'] === 'api')) {
            // API call Kotchasan\ApiController::index
            // api.php เสิร์ฟเฉพาะ API: path แบบ MVC (api.php/-/module/controller/dir) ต้องไม่เรียก
            // คลาสตรง ๆ เพราะจะข้าม api_ips และด่านของ ApiController ทั้งหมด
            $className = '\\Kotchasan\\ApiController';
            $method = 'index';
            if (!isset($route['_dir']) || $route['_dir'] !== 'api') {
                $route = [];
            }
            // If action is numeric, treat it as an ID and set method to index
            if (!empty($route['action']) && preg_match('/^[0-9]+$/', $route['action'])) {
                $modules['id'] = (int) $route['action'];
                $route['action'] = 'index';
                if (!isset($queryParams['action'])) {
                    $modules['action'] = 'index';
                }
            }
        } elseif (isset($route['module']) && isset($route['_mvc']) && isset($route['_dir'])) {
            // Class from URL
            $className = str_replace(' ', '\\', ucwords($route['module'].' '.str_replace(['\\', '/'], ' ', $route['_dir']).' '.$route['_mvc']));
            $method = empty($route['_method']) ? 'index' : $route['_method'];
        } else {
            // No specified method, call the index method
            $method = empty($route['_method']) ? 'index' : $route['_method'];
        }

        if (!class_exists($className)) {
            $this->notFoundStatus();
            throw new \InvalidArgumentException('Class '.$className.' not found');
        } elseif ($this->isCallableAction($className, $method)) {
            // Create the class
            $obj = new $className();
            // Call the method and get response
            $response = $obj->$method(self::$request->withQueryParams($modules)->withAttribute(self::ROUTE_ATTRIBUTE, $route));
            // Send the response if it's a Response object
            if ($response instanceof \Kotchasan\Http\Response) {
                $response->send();
            }
        } else {
            $this->notFoundStatus();
            throw new \InvalidArgumentException('Method '.$method.' not found in '.$className);
        }

        return $this;
    }

    /**
     * คำขอนี้เข้ามาทาง api.php หรือไม่ (ดูจากไฟล์ที่รันจริง ไม่ใช่จาก URL ซึ่งผู้เรียกเขียนได้
     * หลายแบบ เช่น //api.php/... หรือ /x/../api.php/...)
     *
     * @return bool
     */
    protected function isApiEntry()
    {
        $script = $_SERVER['SCRIPT_FILENAME'] ?? '';

        return basename($script === '' ? ($_SERVER['SCRIPT_NAME'] ?? '') : $script) === 'api.php';
    }

    /**
     * ตั้งสถานะ 404 ให้คำขอที่ URL ชี้ไปคลาสหรือเมธอดที่ไม่มี
     *
     * exception ที่โยนต่อจากนี้ยังถูก log เหมือนเดิม แต่เดิมเบราว์เซอร์ได้ 200
     * หน้าว่าง ทั้งที่ไม่มีหน้านี้ — bot และ search engine จึงเห็นเป็นหน้าปกติ
     */
    protected function notFoundStatus()
    {
        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            http_response_code(404);
        }
    }

    /**
     * เมธอดนี้เรียกจาก URL ได้หรือไม่
     *
     * ⚠️ method_exists() เป็นจริงกับ private/protected/static และเมธอดมหัศจรรย์
     * อย่าง __construct ด้วย การเช็คแค่นั้นจึงยิง fatal error ให้ผู้ใช้เห็นแทนที่จะ
     * ตอบว่าไม่มีหน้านี้ และเปิดทางเรียก __construct/__destruct ตรง ๆ
     *
     * @param string $className
     * @param string $method
     *
     * @return bool
     */
    protected function isCallableAction($className, $method)
    {
        if ($method === '' || strpos($method, '__') === 0 || !method_exists($className, $method)) {
            return false;
        }

        try {
            $reflection = new \ReflectionMethod($className, $method);
        } catch (\ReflectionException $e) {
            return false;
        }

        return $reflection->isPublic() && !$reflection->isStatic();
    }

    /**
     * Parse the path and return it as a query string.
     *
     * @param string $path The path, e.g., /a/b/c.html
     * @param array $modules Query string
     *
     * @return array
     */
    public function parseRoutes($path, $modules)
    {
        $base_path = preg_quote(BASE_PATH, '/');

        // Extract only the path excluding the application path and file extension
        if (preg_match('/^'.$base_path.'(.*)(\.html?|\/)$/u', $path, $match)) {
            $my_path = $match[1];
        } elseif (preg_match('/^'.$base_path.'(.*)$/u', $path, $match)) {
            $my_path = $match[1];
        }

        if (!empty($my_path) && !preg_match('/^[a-z0-9]+\.php$/i', $my_path)) {
            $raw_path = $my_path;
            $my_path = rawurldecode($raw_path);

            foreach ($this->rules as $patt => $items) {
                // กฎของ API (ค่าแรกคือ _dir) เทียบกับ path ที่ยังไม่ถอด %xx — ชื่อโมดูลเป็น a-z0-9 ล้วน
                // ไม่มีเหตุให้ถูกเข้ารหัส ถ้ายอมให้ /api/%73ysadmin/... ผ่าน ด่านที่ตรวจ REQUEST_URI
                // จะเห็นคนละชื่อกับที่ถูกเรียกจริง
                if (preg_match($patt, reset($items) === '_dir' ? $raw_path : $my_path, $match)) {
                    foreach ($items as $i => $key) {
                        if (!empty($key) && isset($match[$i + 1]) && !isset($modules[$key])) {
                            $value = $match[$i + 1];
                            if (in_array($key, ['module', 'method', 'action'])) {
                                $value = lcfirst(str_replace(' ', '', ucwords(str_replace('-', ' ', $value))));
                            }
                            $modules[$key] = $value;
                        }
                    }
                    break;
                }
            }
        }

        return $modules;
    }
}
