<?php
/**
 * @filesource modules/download/controllers/download.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Download\Download;

use Kotchasan\Http\Request;

/**
 * แสดงผลไฟล์ดาวน์โหลด (modules/download/download.php?id=)
 *
 * id = payload JSON เข้ารหัสพร้อม MAC ด้วย password_key
 * - ลิงก์ที่ออกด้วย url() ผูกกับผู้ใช้ที่เปิดหน้านั้น (uid) และหมดอายุ (exp):
 *   เปิดได้เฉพาะเมื่อเข้าระบบเป็นคนเดียวกันและยังไม่หมดอายุ — คัดลอกลิงก์ไปเปิดที่อื่นหรือส่งต่อไม่ได้
 * - acl = [คลาส, รหัสเอกสาร]: ทุกครั้งที่ดาวน์โหลดเรียก คลาส::canDownload($login, รหัส) ตรวจสิทธิ์กับเอกสารต้นทางล่าสุด
 *   (ถูกถอดขอบเขตหลังได้ลิงก์ = เปิดไม่ได้ทันที) · คลาสหรือเมธอดหายไป = ปฏิเสธ
 * - payload รุ่นเก่าที่ไม่มี uid/exp เปิดได้แบบเดิมเมื่อ config download_legacy_links ไม่ใช่ false
 *   (โปรเจ็คที่ยังไม่ย้ายมาใช้ url()) · ตั้ง false แล้วลิงก์รุ่นเก่าทั้งหมดถูกปฏิเสธ
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends \Kotchasan\KBase
{
    /**
     * อายุของลิงก์ตั้งต้น (วินาที) — เปิดหน้าใหม่ได้ลิงก์ใหม่
     */
    const TTL = 43200;

    /**
     * ลิงก์ดาวน์โหลดของผู้ใช้ที่ส่งคำขอนี้ (อ่านจาก token ของคำขอปัจจุบัน)
     * ไม่มีผู้ใช้ที่เข้าระบบ = ได้ลิงก์ที่ไม่มีใครเปิดได้ (uid = -1)
     *
     * @param string     $file ไฟล์ (path เต็ม)
     * @param string     $mime
     * @param string     $name ชื่อไฟล์ตอนดาวน์โหลด ('' = ให้เบราว์เซอร์เปิดในแท็บ)
     * @param array|null $acl  [คลาส, รหัสเอกสาร] คลาสต้องมี public static canDownload($login, $id): bool
     * @param int        $ttl  อายุลิงก์ (วินาที)
     *
     * @return string
     */
    public static function url($file, $mime = '', $name = '', $acl = null, $ttl = self::TTL)
    {
        if ($mime === '') {
            $mime = function_exists('mime_content_type') && is_file($file) ? (mime_content_type($file) ?: 'application/octet-stream') : 'application/octet-stream';
        }
        $user = self::currentUser();
        $payload = json_encode([
            'file' => $file,
            'mime' => $mime,
            'name' => $name,
            'uid' => $user ? (int) $user->id : -1,
            'exp' => time() + max(60, (int) $ttl),
            'acl' => $acl === null ? null : [(string) $acl[0], (string) $acl[1]]
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return WEB_URL.'modules/download/download.php?id='.rawurlencode(\Kotchasan\Password::encode($payload, self::$cfg->password_key));
    }

    /**
     * Controller สำหรับการดาวน์โหลดไฟล์
     *
     * @param Request $request
     */
    public function index(Request $request)
    {
        $id = $request->get('id')->toString();
        if ($id) {
            try {
                // ถอดรหัส — ต้องมี MAC: ลิงก์มาจากผู้ใช้ (ค่ารุ่นเก่าที่ไม่มี MAC แก้ IV แล้วเปลี่ยน path ได้)
                $paylaod = \Kotchasan\Password::decode($id, self::$cfg->password_key, true);
                // แปลงเป็น Array
                $json = json_decode($paylaod, true);
                if (!is_array($json) || empty($json['file'])) {
                    throw new \RuntimeException('Invalid payload');
                }
                // ลิงก์ที่ผูกผู้ใช้: ต้องเข้าระบบเป็นคนเดียวกัน และลิงก์ยังไม่หมดอายุ
                if (isset($json['exp']) && (int) $json['exp'] < time()) {
                    self::deny(410, 'This link has expired. Open the page again to get a new link');
                }
                if (isset($json['uid'])) {
                    $user = self::currentUser();
                    if (!$user || (int) $user->id !== (int) $json['uid']) {
                        self::deny(403, 'Please log in to download this file');
                    }
                    // สิทธิ์ ณ ตอนดาวน์โหลด ตามเอกสารต้นทาง
                    if (!empty($json['acl'])) {
                        [$class, $ref] = $json['acl'];
                        if (!is_string($class) || !class_exists($class) || !method_exists($class, 'canDownload') || !$class::canDownload($user, $ref)) {
                            self::deny(403, 'You no longer have access to this file');
                        }
                    }
                } elseif (isset(self::$cfg->download_legacy_links) && self::$cfg->download_legacy_links === false) {
                    self::deny(410, 'This link has expired. Open the page again to get a new link');
                }
                // ตรวจสอบไฟล์
                if (is_file($json['file'])) {
                    // ดาวน์โหลดไฟล์
                    header('Content-Description: File Transfer');
                    header('Content-Type: '.$json['mime']);
                    header('X-Content-Type-Options: nosniff');
                    // ชื่อไฟล์เดิมมีเฉพาะ payload ที่ส่งมาด้วย name ผู้เรียกเดิมไม่ส่งจึงข้ามไป
                    if (!empty($json['name'])) {
                        $name = str_replace(['"', "\r", "\n"], '', $json['name']);
                        header('Content-Disposition: attachment; filename="'.$name.'";'
                            ." filename*=UTF-8''".rawurlencode($json['name']));
                    }
                    header('Content-Transfer-Encoding: binary');
                    header('Expires: 0');
                    // ลิงก์ที่ผูกผู้ใช้ห้ามเก็บในแคชที่ใช้ร่วมกัน
                    header(isset($json['uid']) ? 'Cache-Control: private, no-store' : 'Cache-Control: must-revalidate');
                    header('Pragma: public');
                    header('Content-Length: '.filesize($json['file']));
                    readfile($json['file']);
                    exit;
                }
            } catch (\Exception $e) {
            }
        }
        // ไม่พบไฟล์
        header('HTTP/1.0 404 Not Found');
    }

    /**
     * ผู้ใช้ของคำขอปัจจุบัน จาก Authorization: Bearer · X-Access-Token · cookie auth_token
     *
     * @return object|null
     */
    private static function currentUser()
    {
        if (!self::$request || !class_exists('\\Index\\Auth\\Model')) {
            return null;
        }
        $token = '';
        if (preg_match('/Bearer\s+(.*)$/i', self::$request->getHeaderLine('Authorization'), $match)) {
            $token = $match[1];
        } elseif (self::$request->getHeaderLine('X-Access-Token') !== '') {
            $token = self::$request->getHeaderLine('X-Access-Token');
        } elseif (self::$request->hasCookie('auth_token')) {
            $token = self::$request->cookie('auth_token')->toString();
        }

        return $token === '' ? null : \Index\Auth\Model::getUserByToken($token);
    }

    /**
     * ปฏิเสธการดาวน์โหลด (หน้าข้อความสั้น ๆ)
     *
     * @param int    $status
     * @param string $message
     */
    private static function deny($status, $message)
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        header('Cache-Control: no-store');
        echo \Kotchasan\Language::get($message);
        exit;
    }
}
