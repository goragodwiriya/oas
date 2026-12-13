<?php
/**
 * @filesource modules/index/controllers/usage.php
 *
 * @copyright 2026 Goragod.com
 * @license https://www.kotchasan.com/license/
 *
 * @see https://www.kotchasan.com/
 */

namespace Index\Usage;

use Gcms\Api as ApiController;
use Kotchasan\Http\Request;
use Kotchasan\Http\Response;

/**
 * API Usage Controller
 *
 * Handles usage management endpoints
 *
 * @author Goragod Wiriya <admin@goragod.com>
 *
 * @since 1.0
 */
class Controller extends \Gcms\Table
{
    /**
     * Allowed sort columns for SQL injection prevention
     *
     * @var array
     */
    protected $allowedSortColumns = ['id', 'created_at', 'topic', 'name', 'log_action'];

    /**
     * Get custom parameters for data table
     *
     * @param Request $request
     * @param object $login
     *
     * @return array
     */
    protected function getCustomParams(Request $request, $login): array
    {
        // hasPermission() ปล่อยผ่านทันทีเมื่อ status = 1 · บัญชี demo_mode ได้สถานะ
        // แอดมินมาตั้งแต่สมัคร การถอด can_view_usage_history ออกจาก permission
        // ตอนสร้างบัญชีจึงไม่มีผล ต้องกัน isNotDemoMode() ซ้ำอีกชั้น
        // ไม่งั้นบัญชีตัวอย่างจะเห็นประวัติการใช้งานของสมาชิกทุกคน
        $src = $request->get('src')->filter('a-z0-9_');
        $viewAll = ApiController::hasPermission($login, 'can_view_usage_history');
        if (!$viewAll && $src !== '') {
            // โมดูลให้สิทธิ์ดูประวัติของทุกคนเฉพาะเมื่อเลือกโมดูลนั้น (hook initUsageHistoryModules ใน init.php
            // คืนรายชื่อโมดูลที่ผู้ใช้นี้ดูได้ เช่น ผู้ดูแลการลงทะเบียนดู src=registration ของทุกคน)
            $modules = \Gcms\Controller::initModule([], 'initUsageHistoryModules', $login);
            $viewAll = in_array($src, $modules, true);
        }

        return [
            'src' => $src,
            'log_action' => $request->get('log_action')->topic(20),
            'from' => $request->get('from')->date(),
            'to' => $request->get('to')->date(),
            'member_id' => $viewAll && ApiController::isNotDemoMode($login) ? 0 : $login->id
        ];
    }

    /**
     * Query data to send to DataTable
     *
     * @param array $params
     * @param object $login
     *
     * @return \Kotchasan\QueryBuilder\QueryBuilderInterface
     */
    protected function toDataTable($params, $login)
    {
        return Model::toDataTable($params);
    }

    /**
     * Get filters for table response
     *
     * @param array $params
     * @param object $login
     *
     * @return array
     */
    protected function getFilters($params, $login)
    {
        return [
            'src' => Model::getModuleOptions(),
            'log_action' => Model::getActionOptions($params)
        ];
    }

    /**
     * Runtime table options.
     *
     * @param array $params
     * @param object|null $login
     *
     * @return array
     */
    protected function getOptions(array $params, $login)
    {
        $isSuperAdmin = ApiController::isSuperAdmin($login);

        return [
            '_table' => [
                'showCheckbox' => $isSuperAdmin,
                'actions' => $isSuperAdmin ? [
                    'delete' => 'Delete'
                ] : [],
                'actionButton' => $isSuperAdmin ? 'Process|btn-success' : null
            ]
        ];
    }

    /**
     * Handle delete action
     *
     * @param Request $request
     * @param object $login
     * @return Response
     */
    protected function handleDeleteAction(Request $request, $login)
    {
        if (!ApiController::isSuperAdmin($login)) {
            return $this->errorResponse('Failed to process request', 403);
        }

        $ids = $request->request('ids', [])->toInt();
        $removeCount = Model::remove($ids);

        if (empty($removeCount)) {
            return $this->errorResponse('Delete action failed', 400);
        }

        $msg = 'Deleted successfully';
        \Index\Log\Model::add(0, 'index', 'Delete', $msg, $login->id);
        return $this->redirectResponse('reload', $msg, 200, 0, 'usage');
    }
}
