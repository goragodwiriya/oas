<?php
/**
 * @filesource modules/index/models/categories.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Index\Categories;

use Kotchasan;
use Kotchasan\Language;

/**
 * API Category Model
 *
 * Handles category table operations
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * Get all category for editing
     *
     * @param string $type
     *
     * @return array
     */
    public static function get($type)
    {
        $languages = \Index\Languages\Model::getLanguageColumns();
        $query = static::createQuery()
            ->select('category_id', 'topic', 'language', 'is_active')
            ->from('category')
            ->where(['type', $type]);
        $data = [];
        foreach ($query->fetchAll() as $item) {
            if (!isset($data[$item->category_id])) {
                // แถวแรกที่เจอเติมทุกภาษาไว้ก่อน หมวดหมู่ที่บันทึกแบบไม่ระบุภาษา
                // (language = '') จึงยังแสดงครบทุกช่อง
                $data[$item->category_id]['id'] = $item->category_id;
                $data[$item->category_id]['is_active'] = (int) $item->is_active;
                foreach ($languages as $lng) {
                    $data[$item->category_id][$lng] = $item->topic;
                }
            }
            // แถวของภาษาไหนต้องได้ช่องของภาษานั้น — เดิมทุกช่องได้ข้อความของแถวแรก
            // หน้าแก้หมวดหมู่หลายภาษาจึงแสดงภาษาเดียวซ้ำทุกช่อง แล้วกดบันทึกทีเดียว
            // คำแปลภาษาอื่นถูกเขียนทับหายหมด
            if (in_array($item->language, $languages, true)) {
                $data[$item->category_id][$item->language] = $item->topic;
            }
        }
        if (empty($data)) {
            $data[0] = ['id' => 1, 'is_active' => 1];
            foreach ($languages as $lng) {
                $data[0][$lng] = '';
            }
        }
        return array_values($data);
    }

    /**
     * Save category data
     *
     * @param string $type
     * @param array $save
     * @param bool $multiLanguage
     *
     * @return void
     */
    public static function save($type, $save, $multiLanguage)
    {
        Kotchasan\Database::create()->transaction(function ($connection) use ($type, $save, $multiLanguage) {
            $db = Kotchasan\DB::create($connection);
            // บันทึกแบบลบทั้งชนิดแล้วใส่ใหม่ — ฟอร์มที่ไม่ได้ส่งสถานะหรือสีมา (ฟอร์มรุ่นก่อน
            // หรือ controller ที่สืบทอดไป) ต้องได้ค่าเดิมของรายการนั้นกลับ ไม่ใช่ค่าเริ่มต้น
            $old = [];
            foreach ($db->select('category', ['type', $type], [], ['category_id', 'is_active', 'color']) as $row) {
                $row = (array) $row;
                $old[$row['category_id']] = $row;
            }
            $db->delete('category', ['type', $type], 0);
            foreach ($save as $item) {
                $item['type'] = $type;
                if (!$multiLanguage) {
                    $item['language'] = '';
                }
                $item['is_active'] = (int) ($item['is_active'] ?? $old[$item['category_id']]['is_active'] ?? 1);
                if (!array_key_exists('color', $item) && isset($old[$item['category_id']]['color'])) {
                    $item['color'] = $old[$item['category_id']]['color'];
                }
                $db->insert('category', $item);
            }
        });
    }

    /**
     * กลุ่มคอลัมน์ของตารางหมวดหมู่ (templates/settings/categories.html) — ภาษาละหนึ่งช่อง
     * ไซต์ภาษาเดียวมีแค่ภาษาปัจจุบัน
     *
     * @param bool $multiLanguage
     *
     * @return array ['languages' => [['key' => 'th', 'label' => 'Th'], ...]]
     */
    public static function columnGroups($multiLanguage)
    {
        $languages = [];
        foreach ($multiLanguage ? \Index\Languages\Model::getLanguageColumns() : [Language::name()] as $language) {
            $languages[] = ['key' => $language, 'label' => ucfirst($language)];
        }

        return ['languages' => $languages];
    }
}
