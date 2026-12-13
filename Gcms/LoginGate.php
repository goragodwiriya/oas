<?php
/**
 * @filesource Gcms/LoginGate.php
 *
 * ห้องรอของการเข้าระบบ — จำกัดจำนวนคำขอที่ตรวจรหัสผ่าน (bcrypt) พร้อมกัน
 *
 * bcrypt ใช้ CPU ราว 80 ms ต่อครั้ง (cost 10) เกือบทั้งหมดของการเข้าระบบ ถ้าคนจำนวนมากเข้าระบบพร้อมกัน
 * ทุกคำขอแย่ง CPU กัน คิวของ PHP-FPM เต็ม คำขออื่นของคนที่เข้าระบบแล้วต้องรอตาม และคำขอที่รอเกิน
 * เวลาที่เบราว์เซอร์รอ (30 วินาที) ถูกทิ้ง ทั้งที่เซิร์ฟเวอร์ยังทำ bcrypt ให้ต่อ — ผู้ใช้กดซ้ำ งานยิ่งพอก
 * (วัดบน 2 CPU: 1,000 คนกดพร้อมกัน 481 คนหมดเวลา และคำขอของคนที่เข้าระบบแล้วหมดเวลาตาม)
 *
 * ทางนี้
 * - ช่อง: ตรวจรหัสผ่านพร้อมกันได้ไม่เกิน slots() (ค่าตั้งต้น 2 × จำนวน CPU ที่โปรเซสได้รับจริง)
 * - ที่นั่ง: อีกเท่าจำนวนช่อง คำขอบนที่นั่งรอช่องอยู่ในเซิร์ฟเวอร์ไม่เกิน WAIT วินาที ช่องที่ว่างจึงถูกใช้ต่อทันที
 *   โปรเซส PHP ที่การเข้าระบบใช้ได้มีเพดาน (ช่อง + ที่นั่ง) ที่เหลือรับงานอื่น
 *   ⚠️ ช่อง + ที่นั่ง (2 × login_concurrency) ควรไม่เกินครึ่งหนึ่งของ pm.max_children ของ PHP-FPM
 *   (วัดบน 2 CPU / 16 โปรเซส: 4 ช่อง + 8 ที่นั่ง เหลือโปรเซสให้งานอื่น 4 ตัว คำขอ CSRF หมดเวลา)
 * - บัตรคิว: ไม่ได้ทั้งช่องและที่นั่ง = ได้เลขบัตร (ticket) และเวลานัด (retry_after) ตอบกลับทันที
 *   เวลานัด = (เลขบัตร − จำนวนที่เข้าระบบเสร็จแล้ว) × ช่วงห่างของการเข้าระบบที่วัดได้ขณะมีคิว ÷ PROBE
 *   (นัดเร็วกว่าอัตราที่วัดได้เล็กน้อย เพื่อหยั่งว่าเครื่องรับได้มากกว่านั้นไหม — ถ้าวัดตามอัตราที่คนมาถึงพอดี
 *   ค่าจะติดอยู่ที่อัตรานั้นตลอด) · ฝั่งเบราว์เซอร์ (FormManager) รอแล้วส่งซ้ำพร้อมเลขบัตร (X-Retry-Ticket)
 *   กลับมาแล้วยังไม่ได้ที่ = นัดใหม่ตามตำแหน่งที่เหลือจริง ไม่ต่อท้ายคิว · ถึงคิวแล้วแต่แย่งช่องไม่ได้ = รอนานขึ้นทีละขั้น
 *   เลขบัตรไม่ได้ลงนาม — ปลอมเลขน้อยได้แค่มาถามบ่อยขึ้น ยังต้องได้ช่องว่างเหมือนคนอื่น
 *
 * ช่องและที่นั่งคือ flock บนไฟล์ใน datas/cache/login_gate/ — โปรเซสที่ตายกลางทางคืนเองเมื่อไฟล์ถูกปิด
 * ใช้ได้ทุกโฮสต์ (ไม่ต้องมี APCu หรือ Redis) · ใช้ไม่ได้ (เขียนโฟลเดอร์ไม่ได้) = ไม่จำกัด เหมือนเดิม
 *
 * ค่าตั้ง (settings/config.php): login_concurrency = จำนวนช่อง (0 = ปิดห้องรอ · ไม่ตั้ง = 2 × จำนวน CPU)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Gcms;

class LoginGate extends \Kotchasan\KBase
{
    /**
     * เวลา CPU ต่อการเข้าระบบหนึ่งครั้ง (ms) ก่อนมีค่าที่วัดได้
     */
    const DEFAULT_MS = 120;

    /**
     * เวลานัดสั้นที่สุด / ยาวที่สุด (วินาที) — ยาวสุดแล้วมาถามใหม่ ได้นัดที่แม่นขึ้นตามอัตราล่าสุด
     * (คนที่ถึงคิวแล้วแต่แย่งช่องไม่ได้ รอนานขึ้นทีละ 1.6 เท่า ไม่เกิน 8 วินาที)
     */
    const MIN_WAIT = 0.4;
    const MAX_WAIT = 30.0;

    /**
     * นัดเร็วกว่าอัตราที่วัดได้กี่เท่า
     */
    const PROBE = 1.25;

    /**
     * ช่องมากที่สุดที่ตั้งเองได้ (ค่าเกินนี้ถือว่าไม่ได้จำกัด)
     */
    const MAX_SLOTS = 64;

    /**
     * ที่นั่งรอต่อหนึ่งช่อง
     */
    const SEATS_PER_SLOT = 1;

    /**
     * เวลาที่คำขอบนที่นั่งรอช่องได้ (วินาที) — เกินแล้วได้บัตรคิวแทน
     */
    const WAIT = 2.0;

    /**
     * ขอช่องตรวจรหัสผ่าน
     *
     * @param int $ticket เลขบัตรจากคำตอบครั้งก่อน (header X-Retry-Ticket · 0 = มาครั้งแรก)
     * @param int $attempt ครั้งที่ส่งซ้ำ (header X-Retry-Attempt)
     *
     * @return array ['ok' => true, 'handle' => resource|null, 'cpu' => เวลา CPU ตอนได้ช่อง]
     *               หรือ ['ok' => false, 'retry_after' => วินาที (float), 'ticket' => int]
     */
    public static function acquire($ticket = 0, $attempt = 0)
    {
        $slots = self::slots();
        $dir = self::folder();
        if ($slots < 1 || $dir === null) {
            return ['ok' => true, 'handle' => null];
        }
        $slot = self::grab($dir, 'slot', $slots);
        if ($slot === false) {
            // เปิดไฟล์ช่องไม่ได้ — ห้องรอใช้ไม่ได้ อย่าขวางการเข้าระบบ
            return ['ok' => true, 'handle' => null];
        }
        if ($slot !== null) {
            return ['ok' => true, 'handle' => $slot, 'cpu' => self::cpuTime()];
        }
        $seat = self::grab($dir, 'seat', $slots * self::SEATS_PER_SLOT);
        if (is_resource($seat)) {
            $until = microtime(true) + self::WAIT;
            try {
                do {
                    usleep(mt_rand(5000, 15000));
                    $slot = self::grab($dir, 'slot', $slots);
                    if (is_resource($slot)) {
                        return ['ok' => true, 'handle' => $slot, 'cpu' => self::cpuTime()];
                    }
                } while (microtime(true) < $until);
            } finally {
                flock($seat, LOCK_UN);
                fclose($seat);
            }
        }

        return ['ok' => false] + self::schedule($slots, (int) $ticket, (int) $attempt);
    }

    /**
     * คืนช่อง · นับว่าเข้าระบบเสร็จอีกหนึ่ง · จดช่วงห่างจากครั้งก่อน (ขณะมีคิว) และเวลา CPU ที่ใช้
     *
     * @param array $gate ผลของ acquire()
     */
    public static function release(array $gate)
    {
        $handle = $gate['handle'] ?? null;
        if (!is_resource($handle)) {
            return;
        }
        flock($handle, LOCK_UN);
        fclose($handle);
        $used = isset($gate['cpu']) ? (self::cpuTime() - $gate['cpu']) * 1000 : 0;
        self::update(function (array $state) use ($used) {
            $now = microtime(true);
            $served = (int) ($state['served'] ?? 0) + 1;
            $last = (float) ($state['last'] ?? 0);
            // ช่วงห่างวัดเฉพาะตอนมีคิว — ตอนว่าง ช่วงห่างคือเวลาที่ไม่มีใครมา ไม่ใช่ความเร็วของเครื่อง
            if ((int) ($state['issued'] ?? 0) > $served && $last > 0 && $now - $last < 5) {
                $gap = $now - $last;
                $state['gap'] = isset($state['gap']) ? $state['gap'] * 0.8 + $gap * 0.2 : $gap;
            }
            if ($used > 1) {
                $state['ms'] = isset($state['ms']) ? $state['ms'] * 0.9 + $used * 0.1 : $used;
            }
            $state['served'] = $served;
            $state['last'] = $now;

            return $state;
        });
    }

    /**
     * เวลา CPU ที่โปรเซสนี้ใช้ไปแล้ว (วินาที) · ไม่มี getrusage() = 0
     *
     * @return float
     */
    public static function cpuTime()
    {
        $usage = function_exists('getrusage') ? @getrusage() : false;
        if (!is_array($usage)) {
            return 0.0;
        }

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6 + $usage['ru_stime.tv_sec'] + $usage['ru_stime.tv_usec'] / 1e6;
    }

    /**
     * จำนวนช่อง: login_concurrency ในค่าตั้ง หรือสองเท่าของจำนวน CPU ที่โปรเซสได้รับ
     * (Linux แบ่ง CPU ตามจำนวนโปรเซส — ช่องเท่าจำนวน CPU พอดี การเข้าระบบจะได้ส่วนแบ่งน้อยเกินไป
     * เมื่อคนที่เข้าระบบแล้วใช้งานอยู่ด้วย วัดบน 2 CPU: 2 ช่อง 172 วินาที · 4 ช่อง 122 วินาที ต่อ 1,000 คน)
     *
     * @return int 0 = ไม่จำกัด
     */
    public static function slots()
    {
        $cfg = self::$cfg;
        if (isset($cfg->login_concurrency) && $cfg->login_concurrency !== '') {
            $slots = (int) $cfg->login_concurrency;

            return $slots > 0 && $slots <= self::MAX_SLOTS ? $slots : 0;
        }

        return max(2, min(self::MAX_SLOTS, self::cpus() * 2));
    }

    /**
     * จำนวน CPU ที่โปรเซสนี้ใช้ได้ — โควตาของ cgroup (docker --cpus, VPS แบบคอนเทนเนอร์) มาก่อน
     * อ่านไม่ได้ (open_basedir, Windows) = 2
     *
     * @return int
     */
    public static function cpus()
    {
        static $cpus = null;
        if ($cpus !== null) {
            return $cpus;
        }
        $cpus = 0;
        $info = @file_get_contents('/proc/cpuinfo');
        if (is_string($info)) {
            $cpus = substr_count($info, "\nprocessor") + (strpos($info, 'processor') === 0 ? 1 : 0);
        }
        // cgroup v2: "<quota> <period>" หรือ "max <period>"
        $max = @file_get_contents('/sys/fs/cgroup/cpu.max');
        if (is_string($max) && preg_match('/^(\d+)\s+(\d+)/', trim($max), $m) && (int) $m[2] > 0) {
            $quota = (int) ceil($m[1] / $m[2]);
            $cpus = $cpus > 0 ? min($cpus, $quota) : $quota;
        } else {
            // cgroup v1
            $quota = (int) @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_quota_us');
            $period = (int) @file_get_contents('/sys/fs/cgroup/cpu/cpu.cfs_period_us');
            if ($quota > 0 && $period > 0) {
                $quota = (int) ceil($quota / $period);
                $cpus = $cpus > 0 ? min($cpus, $quota) : $quota;
            }
        }
        if ($cpus < 1) {
            $cpus = 2;
        }

        return $cpus;
    }

    /**
     * ล็อกไฟล์ว่างหนึ่งไฟล์จาก $count ไฟล์ของชนิด $kind (slot · seat)
     *
     * @param string $dir
     * @param string $kind
     * @param int    $count
     *
     * @return resource|null|false resource = ได้ · null = เต็ม · false = เปิดไฟล์ไม่ได้
     */
    private static function grab($dir, $kind, $count)
    {
        $offset = mt_rand(0, $count - 1);
        for ($i = 0; $i < $count; ++$i) {
            $handle = @fopen($dir.$kind.'-'.(($offset + $i) % $count).'.lock', 'c');
            if ($handle === false) {
                return false;
            }
            if (flock($handle, LOCK_EX | LOCK_NB)) {
                return $handle;
            }
            fclose($handle);
        }

        return null;
    }

    /**
     * บัตรคิวและเวลานัดของคำขอที่ไม่ได้ช่อง
     *
     * @param int $slots
     * @param int $ticket เลขบัตรเดิม (0 = ยังไม่มี)
     * @param int $attempt ครั้งที่ส่งซ้ำ
     *
     * @return array ['retry_after' => วินาที, 'ticket' => int]
     */
    private static function schedule($slots, $ticket, $attempt)
    {
        $result = ['retry_after' => self::MIN_WAIT, 'ticket' => $ticket];
        self::update(function (array $state) use ($slots, $ticket, $attempt, &$result) {
            $served = (int) ($state['served'] ?? 0);
            // ไม่มีคิวค้าง (ทุกบัตรเข้าระบบแล้ว) = เริ่มนับต่อจากจำนวนที่เสร็จ
            $issued = max((int) ($state['issued'] ?? 0), $served);
            if ($ticket <= 0 || $ticket > $issued) {
                // มาครั้งแรก หรือเลขที่ไม่เคยออก (เช่นบัตรจากคิวก่อนที่หมดไปแล้ว) = ต่อท้ายคิว
                $ticket = ++$issued;
            }
            $state['issued'] = $issued;
            // ช่วงห่างของการเข้าระบบ: ที่วัดได้ขณะมีคิว หรือเวลา CPU ÷ จำนวน CPU ที่ทำงานพร้อมกันได้
            $step = isset($state['gap'])
                ? (float) $state['gap']
                : (float) ($state['ms'] ?? self::DEFAULT_MS) / 1000 / max(1, min($slots, self::cpus()));
            $ahead = $ticket - $served;
            if ($ahead > $slots) {
                // ยังไม่ถึงคิว: นัดตามตำแหน่งที่เหลือ
                $wait = $ahead * $step / self::PROBE;
            } else {
                // ถึงคิวแล้วแต่แย่งช่องไม่ได้ (เครื่องช้ากว่าที่นัด คนที่ถึงคิวรออยู่หลายคน)
                // รอนานขึ้นทีละขั้น ไม่ให้ทุกคนกลับมาถามทุกครึ่งวินาทีจนกิน CPU ของการเข้าระบบเอง
                $wait = min(8.0, self::MIN_WAIT * pow(1.6, min(8, max(0, $attempt - 1))));
            }
            $result = [
                'retry_after' => round(min(self::MAX_WAIT, max(self::MIN_WAIT, $wait)) + mt_rand(0, 200) / 1000, 2),
                'ticket' => $ticket
            ];

            return $state;
        });

        return $result;
    }

    /**
     * อ่าน-แก้-เขียนสถานะของห้องรอใต้ล็อกเดียว
     *
     * @param callable $change function(array $state): array
     */
    private static function update(callable $change)
    {
        $dir = self::folder();
        $handle = $dir === null ? false : @fopen($dir.'state.json', 'c+');
        if ($handle === false) {
            return;
        }
        try {
            if (!flock($handle, LOCK_EX)) {
                return;
            }
            $state = json_decode((string) stream_get_contents($handle), true);
            $state = $change(is_array($state) ? $state : []);
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode($state));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return string|null โฟลเดอร์ของห้องรอ (null = ใช้ไม่ได้)
     */
    private static function folder()
    {
        static $dir = false;
        if ($dir === false) {
            $dir = ROOT_PATH.DATA_FOLDER.'cache/login_gate/';
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                $dir = null;
            } elseif (!is_writable($dir)) {
                $dir = null;
            }
        }

        return $dir;
    }
}
