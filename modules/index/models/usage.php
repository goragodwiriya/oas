<?php
/**
 * @filesource modules/index/models/usage.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Index\Usage;

use Kotchasan\Database\Sql;

/**
 * API Usage Model
 *
 * Handles usage table operations
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Model extends \Kotchasan\Model
{
    /**
     * Query data to send to DataTable
     *
     * @param array $params
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    public static function toDataTable($params)
    {
        // Filters (AND conditions)
        $where = [];
        if (isset($params['log_action']) && $params['log_action'] !== '') {
            $where[] = ['O.action', $params['log_action']];
        }
        if (!empty($params['from'])) {
            $where[] = ['O.created_at', '>=', $params['from'].' 00:00:00'];
        }
        if (!empty($params['to'])) {
            $where[] = ['O.created_at', '<=', $params['to'].' 23:59:59'];
        }

        // Default query
        $query = self::scopedLogs($params)
            ->select(
                'O.id',
                'O.created_at',
                'O.module src',
                'O.action',
                'O.action log_action',
                'O.topic',
                'O.reason',
                'U.name',
                'U.username'
            )
            ->join('user U', [['U.id', Sql::column('O.member_id')]], 'LEFT')
            ->where($where);

        // Search (OR condition)
        if (!empty($params['search'])) {
            $search = '%'.$params['search'].'%';
            $where = [
                ['U.name', 'LIKE', $search],
                ['O.topic', 'LIKE', $search],
                ['O.reason', 'LIKE', $search]
            ];

            $query->where($where, 'OR');
        }

        return $query;
    }

    /**
     * ประวัติที่ผู้ดูเห็นได้: โมดูลที่เลือก (src) และของตัวเองเมื่อ member_id > 0
     * ตารางและตัวเลือกการกระทำใช้ขอบเขตเดียวกัน — ตัวเลือกไม่บอกการกระทำของคนอื่นที่ดูไม่ได้
     *
     * @param array $params ['src' => โมดูล, 'member_id' => 0 = ทุกคน]
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    private static function scopedLogs($params)
    {
        $query = static::createQuery()->from('logs O');
        if (($params['src'] ?? '') !== '') {
            $query->where(['O.module', $params['src']]);
        }
        if (!empty($params['member_id'])) {
            $query->where(['O.member_id', $params['member_id']]);
        }

        return $query;
    }

    /**
     * ตัวเลือกของตัวกรองการกระทำ (log_action) — เฉพาะที่มีในขอบเขตของผู้ดู
     * (ชื่อพารามิเตอร์ action ใช้ไม่ได้ เป็นพารามิเตอร์ของ router)
     *
     * @param array $params
     *
     * @return array [{value, text}, ...]
     */
    public static function getActionOptions($params)
    {
        return self::scopedLogs($params)
            ->select(Sql::DISTINCT('O.action', 'value'), 'O.action text')
            ->orderBy('O.action')
            ->fetchAll();
    }

    /**
     * Get module options for filters
     *
     * @return array
     */
    public static function getModuleOptions()
    {
        return static::createQuery()
            ->select(Sql::DISTINCT('module', 'text'), Sql::create('LOWER(module) value'))
            ->from('logs')
            ->CacheOn()
            ->fetchAll();
    }

    /**
     * Delete usage
     * Return number of deleted usages
     *
     * @param int|array $ids Usage ID or array of usage IDs
     *
     * @return int
     */
    public static function remove($ids)
    {
        if (empty($ids)) {
            return 0;
        }
        return \Kotchasan\DB::create()->delete('logs', ['id', $ids], 0);
    }
}
