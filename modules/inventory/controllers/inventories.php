<?php
/**
 * @filesource modules/inventory/controllers/inventories.php
 *
 * api/inventory/inventories — ทะเบียนสินค้า (หน้าตั้งค่า)
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 */

namespace Inventory\Inventories;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;

/**
 * ตารางทะเบียนสินค้า
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends \Gcms\Table
{
    /**
     * คอลัมน์ที่ยอมให้เรียงได้
     *
     * @var array
     */
    protected $allowedSortColumns = ['id', 'topic', 'product_code', 'category_id', 'variants', 'price', 'stock'];

    /**
     * สิทธิ์
     *
     * @param Request $request
     * @param object  $login
     *
     * @return true|\Kotchasan\Http\Response
     */
    protected function checkAuthorization(Request $request, $login)
    {
        if (!ApiController::hasPermission($login, 'can_manage_inventory')) {
            return $this->errorResponse('Permission required', 403);
        }

        return true;
    }

    /**
     * ตัวกรอง
     *
     * @param Request $request
     * @param object  $login
     *
     * @return array
     */
    protected function getCustomParams(Request $request, $login): array
    {
        return [
            'category_id' => $request->get('category_id')->topic(),
            'count_stock' => $request->get('count_stock')->toString(),
            'is_active' => $request->get('is_active')->toString()
        ];
    }

    /**
     * Query ข้อมูล
     *
     * @param array       $params
     * @param object|null $login
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    protected function toDataTable($params, $login = null)
    {
        return Model::toDataTable($params);
    }

    /**
     * ตัวเลือกของตัวกรอง
     *
     * ⚠️ ตัวเลือก "ทั้งหมด" ไม่ต้องใส่เอง เทมเพลตประกาศ data-show-all แล้ว JS
     * เติมให้ ถ้าใส่ซ้ำจะได้สองบรรทัด
     *
     * @param array       $params
     * @param object|null $login
     *
     * @return array
     */
    protected function getFilters($params, $login = null)
    {
        $modes = [];
        foreach (Model::countStockModes() as $value => $text) {
            $modes[] = ['value' => (string) $value, 'text' => $text];
        }

        return [
            'category_id' => \Inventory\Category\Controller::init()->toOptions('category_id'),
            'count_stock' => $modes,
            'is_active' => [
                ['value' => '1', 'text' => '{LNG_Published}'],
                ['value' => '0', 'text' => '{LNG_Unpublished}']
            ]
        ];
    }

    /**
     * เติมข้อมูลที่หน้าเว็บต้องใช้ลงในแต่ละแถว
     *
     * ⚠️ ห้ามสร้างคอลัมน์ *_text ไว้จัดรูปแบบตัวเลข TableManager ทำให้อยู่แล้ว
     * ผ่าน data-format="currency" ที่นี่เหลือแค่ป้ายของวิธีนับสต๊อก ซึ่งเป็น
     * คีย์ภาษา ต้องส่งเป็นคีย์ไปให้ data-template แปลฝั่งหน้าเว็บ
     * (เซลล์ธรรมดาไม่ผ่านตัวแปลภาษา จะเห็นคีย์ดิบ)
     *
     * @param array       $datas
     * @param object|null $login
     *
     * @return array
     */
    protected function formatDatas(array $datas, $login = null): array
    {
        $modes = Model::countStockModes();
        foreach ($datas as $item) {
            $item->count_stock_text = isset($modes[$item->count_stock])
                ? $modes[$item->count_stock]
                : (string) $item->count_stock;
            // DECIMAL มาเป็นสตริง — ตัวจัดรูปแบบช่วงราคาเทียบเป็นตัวเลข
            $item->price = (float) $item->price;
            $item->price_max = (float) $item->price_max;
            $item->stock = (float) $item->stock;
            // รูปของแบบแรก (ไม่มี = รูปของแบบอื่นในสินค้าเดียวกัน) · สตริง 'null' ให้ CSS แสดงไอคอนแทน
            $item->image = \Inventory\Detail\Model::imageUrl((int) $item->id) ?? 'null';
        }

        return $datas;
    }

    /**
     * ลบสินค้าที่เลือก
     *
     * สินค้าที่มีประวัติการเคลื่อนไหวลบไม่ได้ (สมุดบัญชีจะอ้างถึงของที่ไม่มีอยู่)
     * ต้องบอกให้ชัดว่าลบตัวไหนไม่ได้เพราะอะไร ไม่ใช่ล้มทั้งชุดเงียบ ๆ
     *
     * @param Request $request
     * @param object  $login
     *
     * @return \Kotchasan\Http\Response
     */
    protected function handleDeleteAction(Request $request, $login)
    {
        if (!ApiController::canModify($login, 'can_manage_inventory')) {
            return $this->errorResponse('Permission required', 403);
        }

        $ids = $request->request('ids', [])->toInt();
        if (empty($ids)) {
            return $this->errorResponse('No data to delete', 400);
        }

        $removed = 0;
        $refused = [];
        foreach ($ids as $id) {
            try {
                if (\Inventory\Product\Model::remove($id)) {
                    ++$removed;
                }
            } catch (\Exception $e) {
                $refused[] = self::exceptionMessage($e);
            }
        }

        if ($removed === 0) {
            return $this->errorResponse(empty($refused) ? 'Delete action failed' : $refused[0], 400);
        }

        \Index\Log\Model::add(0, 'inventory', 'Delete',
            '{LNG_Delete} {LNG_Inventory} ID : '.implode(', ', $ids), $login->id);

        $message = 'Deleted '.$removed.' item(s)';
        if (!empty($refused)) {
            $message .= ' — '.$refused[0];
        }

        return $this->redirectResponse('reload', $message, 200, 0, 'table');
    }

    /**
     * เปิด/ปิดการใช้งานสินค้าจากปุ่มในแถว — ทั้งสินค้า (ทุกแบบหยุดขายพร้อมกัน)
     *
     * @param Request $request
     * @param object  $login
     *
     * @return \Kotchasan\Http\Response
     */
    protected function handleActiveAction(Request $request, $login)
    {
        if (!ApiController::canModify($login, 'can_manage_inventory')) {
            return $this->errorResponse('Permission required', 403);
        }

        $id = $request->request('id')->toInt();
        $row = \Kotchasan\Model::createDB()->first('inventory_product', ['id' => $id]);
        if (!$row) {
            return $this->errorResponse('No data available', 404);
        }
        $active = empty($row->is_active) ? 1 : 0;
        \Inventory\Product\Model::saveProduct($id, ['is_active' => $active]);

        return $this->successResponse(['id' => $id, 'is_active' => $active], 'OK');
    }

    /**
     * โหมดการนับสต๊อก — เผื่อคอนโทรลเลอร์อื่นเรียกใช้ ประกาศไว้ที่โมเดลที่เดียว
     *
     * @return array
     */
    public static function countStockModes()
    {
        return Model::countStockModes();
    }
}
