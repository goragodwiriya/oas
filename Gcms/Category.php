<?php
/**
 * @filesource Gcms/Category.php
 *
 * @copyright 2016 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Gcms;

/**
 * คลาสสำหรับจัดการข้อมูลหมวดหมู่
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Category
{
    /**
     * ชื่อตารางหมวดหมู่
     *
     * @var string
     */
    protected $table = 'category';

    /**
     * อาร์เรย์สำหรับเก็บข้อมูลหมวดหมู่
     *
     * @var array
     */
    private $datas = [];

    /**
     * อาร์เรย์สำหรับเก็บข้อมูลหมวดหมู่
     *
     * @var array
     */
    protected $categories = [
        'department' => '{LNG_Department}'
    ];

    /**
     * คืนค่าหมวดหมู่ทั้งหมด
     *
     * @return array
     */
    protected function categories()
    {
        return $this->categories;
    }

    /**
     * คืนค่ารายการประเภทของหมวดหมู่ที่มีอยู่
     *
     * @return array
     */
    public function typies()
    {
        $categories = self::items();

        return empty($categories) ? [] : array_keys($categories);
    }

    /**
     * คืนค่าหมวดหมู่ทั้งหมด
     *
     * @return array
     */
    public static function items()
    {
        return (new static())->categories();
    }

    /**
     * คืนชื่อของหมวดหมู่ตามประเภท
     * หากไม่พบจะคืนค่าว่าง
     *
     * @param string $type
     *
     * @return string
     */
    public function name($type)
    {
        $categories = self::items();

        return isset($categories[$type]) ? $categories[$type] : '';
    }

    /**
     * โหลดข้อมูลหมวดหมู่จากฐานข้อมูล
     *
     * @param bool $sortById เรียงลำดับตาม category_id ถ้า true, ตามหัวเรื่องถ้า false
     * @param bool $all รวมหมวดหมู่ทั้งหมดถ้า true, เฉพาะที่เผยแพร่ถ้า false
     * @param bool $cache ใช้แคชถ้า true
     * @param bool $multiple_language รวมหลายภาษา
     *
     * @return static
     */
    public static function init($sortById = true, $all = true, $cache = true, $multiple_language = false)
    {
        // สร้างออบเจ็กต์ใหม่
        $obj = new static;
        $types = $obj->typies();

        if (!empty($types)) {
            $where = [['type', $types]];

            if ($multiple_language) {
                $where[] = ['language', \Kotchasan\Language::name()];
            }

            if (!$all) {
                $where[] = ['is_active', 1];
            }

            // สร้างและเรียกใช้คำสั่ง query
            $query = \Kotchasan\Model::createQuery()
                ->select('category_id', 'topic', 'type')
                ->from($obj->table)
                ->where($where)
                ->orderBy($sortById ? 'category_id' : 'topic');

            if ($cache) {
                $query->cacheOn();
            }

            foreach ($query->fetchAll() as $item) {
                $obj->datas[$item->type][$item->category_id] = $item->topic;
            }
        }

        return $obj;
    }

    /**
     * คืนค่าหมวดหมู่สำหรับใช้ใน select dropdown
     *
     * @param string $type ประเภทของหมวดหมู่
     * @param bool $by_id คืนค่าเป็น id ถ้า true, เป็นหัวเรื่องถ้า false
     * @param array|null $include กรองเฉพาะรายการที่ต้องการ
     * @param array $beforeItems รายการที่ต้องการแทรกก่อนหมวดหมู่หลัก เช่น ["" => "LNG_Please select"] (รูปแบบเดียวกับผลลัพธ์)
     *
     * @return array
     */
    public function toOptions($type, $by_id = true, $include = null, $beforeItems = [])
    {
        if (empty($this->datas[$type])) {
            return [];
        }

        if (is_array($include)) {
            $filteredData = [];
            foreach ($this->datas[$type] as $key => $value) {
                $check = $by_id ? $key : $value;
                if (in_array($check, $include)) {
                    $filteredData[] = ['value' => $key, 'text' => $value];
                }
            }

            return $filteredData;
        }

        $datas = $beforeItems + $this->datas[$type];

        // คืนค่าเป็นหัวเรื่องถ้า $by_id เป็น false
        if (!$by_id) {
            return array_map(function ($value) {
                return ['value' => $value, 'text' => $value];
            }, $datas);
        }

        return array_map(function ($value, $key) {
            return ['value' => $key, 'text' => $value];
        }, $datas, array_keys($datas));
    }

    /**
     * ตรวจสอบว่าหมวดหมู่ไม่มีรายการหรือไม่
     *
     * @param string $type
     *
     * @return bool
     */
    public function isEmpty($type)
    {
        return empty($this->datas[$type]);
    }

    /**
     * คืนค่าหัวเรื่องของหมวดหมู่โดย category_id
     * คืนค่า default ถ้าไม่พบ
     *
     * @param string $type
     * @param string|int $category_id
     * @param string $default ค่าเริ่มต้นถ้าไม่พบ
     *
     * @return string
     */
    public function get($type, $category_id, $default = '')
    {
        return empty($this->datas[$type][$category_id]) ? $default : $this->datas[$type][$category_id];
    }

    /**
     * คืนค่า key แรกของหมวดหมู่
     * คืนค่า null ถ้าไม่มีรายการ
     *
     * @param string $type
     *
     * @return int|null
     */
    public function getFirstKey($type)
    {
        if (isset($this->datas[$type])) {
            reset($this->datas[$type]);

            return key($this->datas[$type]);
        }

        return null;
    }

    /**
     * ตัวเลือกของหมวดหมู่ที่ใช้งานอยู่ (is_active = 1) สำหรับเลือกให้สมาชิกหรือรายการ
     * ค่าที่ถืออยู่แต่ถูกปิดใช้งานไปแล้ว ยังอยู่ในรายการต่อท้ายพร้อม "(ไม่ใช้งาน)"
     * ไม่งั้นแค่เปิดฟอร์มแล้วกดบันทึก ค่าเดิมจะหายไปเงียบ ๆ
     *
     * @param string     $type
     * @param string|int $current ค่าที่ถืออยู่ ('' = ไม่มี)
     *
     * @return array [['value' => category_id, 'text' => topic], ...] · [] = ยังไม่มีรายการที่ใช้งาน
     */
    public static function activeOptions($type, $current = '')
    {
        $active = static::init(true, false);
        $options = $active->toOptions($type);
        $current = (string) $current;
        if ($current !== '' && !$active->exists($type, $current)) {
            $options[] = [
                'value' => $current,
                'text' => static::init()->get($type, $current, $current).' ('.\Kotchasan\Language::get('Inactive').')'
            ];
        }

        return $options;
    }

    /**
     * มีรายการที่ใช้งานอยู่ของหมวดหมู่นี้หรือไม่
     * ความสามารถที่ขึ้นกับหมวดหมู่ (เช่น ตำแหน่ง) ใช้ตัดสินว่าจะแสดงหรือไม่
     *
     * @param string $type
     *
     * @return bool
     */
    public static function hasActive($type)
    {
        return !static::init(true, false)->isEmpty($type);
    }

    /**
     * ชื่อของหมวดหมู่ที่สมาชิกถืออยู่ จาก user_meta (ค่าแรก) เช่น metaText('position', $user->metas)
     * รายการที่ถูกปิดใช้งานแล้วยังคืนชื่อเดิม (เอกสารเก่าพิมพ์ซ้ำได้เหมือนเดิม)
     *
     * @param string $type
     * @param array  $metas ['position' => ['3'], 'department' => ['1'], ...]
     * @param string $default
     *
     * @return string
     */
    public static function metaText($type, $metas, $default = '')
    {
        $id = static::heldValue($type, $metas);

        return $id === '' ? $default : static::init()->get($type, $id, $default);
    }

    /**
     * ค่าแรกของชนิดนี้ใน user_meta ของสมาชิก
     *
     * @param string $type
     * @param array  $metas
     *
     * @return string '' = ไม่มี
     */
    protected static function heldValue($type, $metas)
    {
        $values = is_array($metas) && isset($metas[$type]) ? array_values((array) $metas[$type]) : [];

        return isset($values[0]) ? (string) $values[0] : '';
    }

    /**
     * ช่องหมวดหมู่ของสมาชิก — ทุกชนิดใน $categories ของ Gcms\Category (แผนก ตำแหน่ง และชนิดที่โปรเจ็คเพิ่ม)
     * เก็บใน user_meta ชื่อเดียวกับชนิด คนละหนึ่งค่า ฟอร์มโปรไฟล์ ตารางสมาชิก และการบันทึกวนจากรายการนี้
     * เพิ่มชนิดใน $categories แล้วได้ช่อง คอลัมน์ และตัวกรองเอง
     * ชนิดที่ยังไม่มีรายการที่ใช้งาน (และสมาชิกไม่ได้ถือค่าไว้) ไม่อยู่ในรายการ
     *
     * @param array $metas  user_meta ของสมาชิก ['department' => ['1'], ...] ([] = สมาชิกใหม่)
     * @param array $except ชนิดที่ฟอร์มวางเป็นช่องของตัวเอง เช่น ['department']
     *
     * @return array [['name' => ชนิด, 'label' => ชื่อที่แปลแล้ว, 'value' => ค่าที่ถือ, 'options' => activeOptions()], ...]
     */
    public static function memberFields($metas = [], array $except = [])
    {
        $fields = [];
        foreach (static::items() as $type => $label) {
            if (in_array($type, $except, true)) {
                continue;
            }
            $value = static::heldValue($type, $metas);
            $options = static::activeOptions($type, $value);
            if (!empty($options)) {
                $fields[] = [
                    'name' => $type,
                    'label' => \Kotchasan\Language::trans($label),
                    'value' => $value,
                    'options' => $options
                ];
            }
        }

        return $fields;
    }

    /**
     * ตรวจค่าหมวดหมู่ของสมาชิกที่ส่งมาจากฟอร์ม (หนึ่งคนหนึ่งค่าต่อชนิด)
     * ไม่ได้ส่งชนิดนั้นมา = คงเดิม · ค่าเดิม = คงเดิม (แม้ปิดใช้งานแล้ว) · '' = ล้าง
     * ค่าใหม่ต้องเป็นรายการที่ใช้งานอยู่
     *
     * @param array $posted ['department' => '1', ...] เฉพาะชนิดที่ฟอร์มส่งมา
     * @param array $metas  user_meta ปัจจุบันของสมาชิก
     *
     * @return array [metas ที่ต้องบันทึก ['position' => ['2'] หรือ []], errors ['position' => 'Invalid value']]
     */
    public static function memberValues(array $posted, $metas = [])
    {
        $save = [];
        $errors = [];
        $active = null;
        foreach (array_keys(static::items()) as $type) {
            if (!array_key_exists($type, $posted)) {
                continue;
            }
            $value = trim((string) $posted[$type]);
            $current = static::heldValue($type, $metas);
            if ($value === $current) {
                continue;
            }
            if ($value === '') {
                $save[$type] = [];
                continue;
            }
            // ตรวจกับฐานข้อมูลจริง ไม่ใช้ query cache — รายการที่เพิ่งปิดใช้งาน (รวมที่แก้นอกระบบ) ต้องไม่ถูกรับ
            $active = $active ?? static::init(true, false, false);
            if ($active->exists($type, $value)) {
                $save[$type] = [$value];
            } else {
                $errors[$type] = 'Invalid value';
            }
        }

        return [$save, $errors];
    }

    /**
     * ตรวจสอบว่าหมวดหมู่ที่กำหนดมีอยู่หรือไม่
     *
     * @param string $type
     * @param string|int $category_id
     *
     * @return bool
     */
    public function exists($type, $category_id)
    {
        return isset($this->datas[$type][$category_id]);
    }

    /**
     * บันทึกหมวดหมู่หรือเรียกคืน ID ถ้ามีอยู่แล้ว
     *
     * @param string $type
     * @param string $topic
     * @param string $language
     *
     * @return int หมวดหมู่ ID
     */
    public static function save($type, $topic, $language = '')
    {
        $topic = trim($topic);
        if ($topic === '') {
            return 0;
        }

        $obj = new static;

        $db = \Kotchasan\DB::create();

        // ตรวจสอบว่าหมวดหมู่มีอยู่แล้วหรือไม่
        $existingCategory = $db->first($obj->table, [
            ['type', $type],
            ['language', $language],
            ['topic', $topic]
        ]);

        if ($existingCategory) {
            return $existingCategory->category_id;
        }

        // รับ ID หมวดหมู่ใหม่
        $category_id = $db->nextId($obj->table, ['type', $type], 'category_id');

        // บันทึกหมวดหมู่ใหม่
        $db->insert($obj->table, [
            'type' => $type,
            'category_id' => $category_id,
            'language' => $language,
            'topic' => $topic
        ]);

        return $category_id;
    }
}
